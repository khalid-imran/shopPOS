<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_creates_shop_resets_password_and_deactivates(): void
    {
        $admin = Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => 'secret-pass']);
        $this->actingAs($admin, 'admin');

        $this->post('/admin/shops', [
            'shop_name' => 'Karim Store', 'owner_name' => 'Karim', 'mobile' => '01800000000', 'password' => 'starting-pass',
        ])->assertRedirect();

        $shop = Shop::where('name', 'Karim Store')->firstOrFail();
        $owner = User::where('mobile', '01800000000')->firstOrFail();
        $this->assertSame($shop->id, $owner->shop_id);
        $this->assertNotNull($shop->invoiceSetting, 'invoice settings are created with the shop');
        $this->assertTrue(Hash::check('starting-pass', $owner->password));

        $this->post("/admin/shops/{$shop->id}/password", ['password' => 'brand-new-pass'])->assertRedirect();
        $this->assertTrue(Hash::check('brand-new-pass', $owner->fresh()->password));

        $this->post("/admin/shops/{$shop->id}/toggle")->assertRedirect();
        $this->assertSame('inactive', $shop->fresh()->status);

        $this->get('/admin/shops')->assertOk()->assertSee('Karim Store');
    }

    public function test_operator_can_create_a_demo_shop_with_products_and_the_owner_can_log_in(): void
    {
        $admin = Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => '12345678']);
        $this->actingAs($admin, 'admin');

        $this->post('/admin/shops', [
            'shop_name' => 'Demo Beauty', 'owner_name' => 'Nabila', 'email' => 'nabila@example.com',
            'password' => '12345678', 'catalog' => 'cosmetics',
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '100 products added'));

        $shop = Shop::where('name', 'Demo Beauty')->firstOrFail();
        $this->assertSame(100, \App\Models\Product::withoutGlobalScopes()->where('shop_id', $shop->id)->count());

        // Loading another catalogue into the same shop from its page.
        $this->post("/admin/shops/{$shop->id}/demo-catalog", ['catalog' => 'general'])->assertSessionHas('status');
        $this->assertSame(200, \App\Models\Product::withoutGlobalScopes()->where('shop_id', $shop->id)->count());

        $this->post("/admin/shops/{$shop->id}/demo-catalog", ['catalog' => 'furniture'])->assertSessionHasErrors('catalog');

        // The owner signs in to the app with the account the operator created.
        $this->withHeader('Referer', 'http://localhost/login')
            ->postJson('/api/login', ['login' => 'nabila@example.com', 'password' => '12345678'])
            ->assertOk()->assertJsonPath('shop.name', 'Demo Beauty');
    }

    public function test_dashboard_kpis_add_up_across_shops(): void
    {
        $alice = $this->owner(['name' => 'Alice Store']);
        $bob = $this->owner(['name' => 'Bob Store']);
        $idle = $this->owner(['name' => 'Idle Store']);
        $this->owner(['name' => 'Closed Store', 'status' => 'inactive']);

        $sell = function ($owner, int $price, int $qty) {
            $p = $this->product($owner->shop, ['price' => $price]);
            $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload([['product_id' => $p->id, 'qty' => $qty]], [
                'payments' => [['method' => 'cash', 'amount' => $price * $qty]],
            ]))->assertCreated();
        };
        $sell($alice, 10000, 3); // ৳300
        $sell($bob, 5000, 1);    // ৳50

        $admin = Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => '12345678']);
        $response = $this->actingAs($admin, 'admin')->get('/admin')->assertOk();

        $kpis = $response->viewData('kpis');
        $this->assertSame(35000, $kpis['sales_today']);
        $this->assertSame(35000, $kpis['sales_month']);
        $this->assertSame(2, $kpis['invoices_today']);
        $this->assertSame(4, $kpis['shops']);
        $this->assertSame(3, $kpis['active_shops']);
        $this->assertSame(1, $kpis['inactive_shops']);
        $this->assertSame(2, $kpis['selling_week']);
        $this->assertEquals(67, $kpis['engagement_pct']); // 2 of 3 active shops sold this week
        $this->assertSame(17500, $kpis['avg_basket']);

        $this->assertSame('Alice Store', $response->viewData('topShops')->first()->name);
        $this->assertSame(['Idle Store'], $response->viewData('attention')->map(fn ($r) => $r['shop']->name)->all());
        $response->assertSee('৳ 350', false)->assertSee('Needs attention');
    }

    public function test_admin_panel_requires_operator_login(): void
    {
        $this->get('/admin/shops')->assertRedirect('/admin/login');

        // A shop owner session is not an operator session.
        $owner = $this->owner();
        $this->actingAs($owner, 'web')->get('/admin/shops')->assertRedirect('/admin/login');
    }
}
