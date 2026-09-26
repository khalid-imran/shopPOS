<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Services\DemoCatalog;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_catalogue_has_exactly_100_valid_unique_products(): void
    {
        foreach (array_keys(DemoCatalog::TYPES) as $type) {
            $rows = collect(DemoCatalog::items($type))->flatten(1);
            $this->assertCount(100, $rows, $type);
            $this->assertCount(100, $rows->pluck(0)->unique(), "$type titles must be unique");
            foreach ($rows as [$title, $brand, $unit, $price]) {
                $this->assertContains($unit, Product::UNITS, "$type: $title");
                $this->assertGreaterThan(0, $price, "$type: $title");
                $this->assertNotEmpty($brand, "$type: $title");
            }
        }
    }

    public function test_loading_is_scoped_to_the_shop_and_idempotent(): void
    {
        $alice = $this->owner();
        $bob = $this->owner();
        $catalog = app(DemoCatalog::class);

        $first = $catalog->load($alice->shop, 'cosmetics');
        $again = $catalog->load($alice->shop, 'cosmetics');

        $this->assertSame(100, $first['created']);
        $this->assertSame(0, $again['created']);
        $this->assertSame(100, $again['skipped']);
        $this->assertSame(100, Product::withoutGlobalScopes()->where('shop_id', $alice->shop_id)->count());
        $this->assertSame(0, Product::withoutGlobalScopes()->where('shop_id', $bob->shop_id)->count());
        $this->assertNull(app(Tenant::class)->shop(), 'tenant is restored after loading');

        // Owner sees them in the POS catalogue, with some low / out of stock for the dashboard.
        $this->actingAsOwner($alice)->getJson('/api/pos/catalog')->assertJsonCount(100, 'products');
        $kpis = $this->getJson('/api/dashboard')->json('kpis');
        $this->assertGreaterThan(0, $kpis['low_stock']);
        $this->assertGreaterThan(0, $kpis['out_of_stock']);
    }

    public function test_sample_sales_leave_stock_at_the_intended_levels(): void
    {
        $owner = $this->owner();
        $result = app(DemoCatalog::class)->load($owner->shop, 'grocery', 2);

        $this->assertSame(100, $result['created']);
        $this->assertGreaterThan(0, $result['sales']);
        $this->assertSame($result['sales'], Sale::withoutGlobalScopes()->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, Product::withoutGlobalScopes()->where('shop_id', $owner->shop_id)->where('stock_qty', '<', 0)->count());
        $this->assertLessThan(200, Product::withoutGlobalScopes()->where('shop_id', $owner->shop_id)->max('stock_qty'), 'history stock was trimmed back');
    }

    public function test_demo_catalog_command_loads_by_owner_login(): void
    {
        $owner = $this->owner();

        $this->artisan('demo:catalog', ['shop' => $owner->email, 'type' => 'general'])->assertSuccessful();
        $this->assertSame(100, Product::withoutGlobalScopes()->where('shop_id', $owner->shop_id)->count());

        $this->artisan('demo:catalog', ['shop' => 'nobody@example.com', 'type' => 'general'])->assertFailed();
    }
}
