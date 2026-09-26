<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_kpis_match_raw_sales_and_returns_for_every_filter(): void
    {
        Carbon::setTestNow('2026-09-15 06:00:00'); // 12:00 in Dhaka
        $owner = $this->owner();
        $shop = $owner->shop;
        [$soapCat, $foodCat] = $this->inShop($shop, fn () => [Category::create(['name' => 'Soap']), Category::create(['name' => 'Food'])]);
        $soap = $this->product($shop, ['price' => 5000, 'cost_price' => 4000, 'category_id' => $soapCat->id, 'stock_qty' => 100]);
        $rice = $this->product($shop, ['price' => 8000, 'cost_price' => 7000, 'category_id' => $foodCat->id, 'unit' => 'kg', 'stock_qty' => 100, 'low_stock_threshold' => 0]);
        $low = $this->product($shop, ['stock_qty' => 1, 'low_stock_threshold' => 5]);
        $this->product($shop, ['stock_qty' => 0]);
        $this->actingAsOwner($owner);

        $sell = function (array $items, string $method, string $at) {
            $total = collect($items)->sum(fn ($i) => (int) round($i[2] * $i[1]));

            return $this->postJson('/api/sales', [
                'client_uuid' => (string) Str::uuid(), 'offline' => true, 'sold_at' => $at,
                'items' => collect($items)->map(fn ($i) => ['product_id' => $i[0], 'qty' => $i[1]])->all(),
                'payments' => [['method' => $method, 'amount' => $total]],
            ])->assertCreated()->json();
        };

        // Yesterday (Dhaka): one soap sale.
        $sell([[$soap->id, 2, 5000]], 'cash', '2026-09-14T10:00:00+06:00');
        // Today: soap by bKash, rice by cash.
        $todaySoap = $sell([[$soap->id, 1, 5000]], 'bkash', '2026-09-15T09:00:00+06:00');
        $sell([[$rice->id, 1.5, 8000]], 'cash', '2026-09-15T10:30:00+06:00');
        // Today: return one of YESTERDAY's soaps -> reduces today's net, not yesterday's.
        $yesterdaySale = Sale::withoutGlobalScopes()->orderBy('id')->first();
        $this->postJson('/api/returns', [
            'sale_id' => $yesterdaySale->id, 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $yesterdaySale->items()->first()->id, 'qty' => 1, 'reason' => 'damaged', 'resellable' => false]],
        ])->assertCreated();

        $today = $this->getJson('/api/dashboard?range=today')->assertOk();
        // 50 + 120 - 50 refund = 120
        $today->assertJsonPath('kpis.sales.net', 12000)
            ->assertJsonPath('kpis.sales.invoices', 2)
            ->assertJsonPath('kpis.sales.previous_net', 10000)
            ->assertJsonPath('kpis.sales.change_pct', 20)
            ->assertJsonPath('kpis.returns.count', 1)
            ->assertJsonPath('kpis.returns.value', 5000)
            ->assertJsonPath('kpis.average_basket', 6000)
            ->assertJsonPath('kpis.low_stock', 1)
            ->assertJsonPath('kpis.out_of_stock', 1)
            ->assertJsonPath('kpis.monthly_revenue.net', 22000)
            // month net 220 - cost (80 + 40 + 105 - 40 returned) = 220 - 185
            ->assertJsonPath('kpis.gross_profit_month.value', 3500);

        $this->assertSame(5000, collect($today->json('trend'))->firstWhere('label', '09:00')['value']);
        $this->assertSame(-5000, collect($today->json('trend'))->firstWhere('label', '12:00')['value']);

        // Category filter: soap only -> 50 today - 50 refund = 0; food -> 120.
        $this->getJson("/api/dashboard?range=today&category_id={$soapCat->id}")
            ->assertJsonPath('kpis.sales.net', 0)
            ->assertJsonPath('kpis.sales.invoices', 1)
            ->assertJsonPath('kpis.low_stock', 1);
        $this->getJson("/api/dashboard?range=today&category_id={$foodCat->id}")->assertJsonPath('kpis.sales.net', 12000);

        // Payment filter: bKash only -> just the soap sale today.
        $this->getJson('/api/dashboard?range=today&payment_method=mobile')
            ->assertJsonPath('kpis.sales.net', 5000)
            ->assertJsonPath('kpis.sales.invoices', 1);

        // Filtered (raw) path agrees with the summary-table path when the filter matches everything.
        $all = $this->getJson('/api/dashboard?range=this_month')->json('kpis.sales');
        $this->assertSame(22000, $all['net']);
        $this->assertSame(3, $all['invoices']);

        $yesterday = $this->getJson('/api/dashboard?range=yesterday')->json('kpis.sales');
        $this->assertSame(10000, $yesterday['net']);
        $this->assertNotNull($todaySoap['id']);
    }
}
