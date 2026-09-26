<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_shop_never_sees_another_shops_data(): void
    {
        $alice = $this->owner(['name' => 'Alice Store']);
        $bob = $this->owner(['name' => 'Bob Store']);
        $bobProduct = $this->product($bob->shop, ['title' => 'Bob Secret Soap']);
        $aliceProduct = $this->product($alice->shop, ['title' => 'Alice Soap']);

        $this->actingAsOwner($bob)->postJson('/api/sales', $this->salePayload([
            ['product_id' => $bobProduct->id, 'qty' => 1],
        ], ['payments' => [['method' => 'cash', 'amount' => 10000]]]))->assertCreated();
        $bobSaleId = \App\Models\Sale::withoutGlobalScopes()->where('shop_id', $bob->shop_id)->value('id');

        $this->actingAsOwner($alice);

        $this->getJson('/api/products')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.title', 'Alice Soap');
        $this->getJson('/api/pos/catalog')->assertOk()->assertJsonCount(1, 'products');
        $this->getJson("/api/products/{$bobProduct->id}")->assertNotFound();
        $this->putJson("/api/products/{$bobProduct->id}", ['title' => 'x', 'unit' => 'pcs', 'price' => 1])->assertNotFound();
        $this->deleteJson("/api/products/{$bobProduct->id}")->assertNotFound();
        $this->getJson('/api/products/lookup?code='.$bobProduct->barcode)->assertNotFound();

        $this->getJson('/api/sales')->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/sales/{$bobSaleId}")->assertNotFound();

        // Cannot sell another shop's product or return another shop's invoice.
        $this->postJson('/api/sales', $this->salePayload([['product_id' => $bobProduct->id, 'qty' => 1]], [
            'payments' => [['method' => 'cash', 'amount' => 10000]],
        ]))->assertUnprocessable();
        $this->postJson('/api/returns', [
            'sale_id' => $bobSaleId, 'refund_method' => 'cash',
            'items' => [['sale_item_id' => 1, 'qty' => 1, 'reason' => 'damaged', 'resellable' => true]],
        ])->assertNotFound();
        $this->postJson('/api/stock/adjust', [
            'product_id' => $bobProduct->id, 'mode' => 'set', 'qty' => 0, 'reason' => 'lost',
        ])->assertNotFound();

        $this->assertEquals(9, $bobProduct->fresh()->stock_qty);
        $this->assertEquals(10, $aliceProduct->fresh()->stock_qty);
    }

    public function test_deactivated_shop_cannot_log_in_or_use_the_api(): void
    {
        $owner = $this->owner();
        $owner->shop->update(['status' => 'inactive']);

        $this->postJson('/api/login', ['login' => $owner->email, 'password' => 'password'])
            ->assertUnprocessable();

        $this->actingAsOwner($owner)->getJson('/api/me')->assertForbidden()->assertJsonPath('code', 'shop_inactive');
    }

    public function test_owner_logs_in_with_mobile_or_email(): void
    {
        $owner = $this->owner();
        $this->withHeader('Referer', 'http://localhost/login');

        $this->postJson('/api/login', ['login' => $owner->mobile, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.id', $owner->id);

        $this->postJson('/api/login', ['login' => strtoupper($owner->email), 'password' => 'wrong'])
            ->assertUnprocessable();
    }
}
