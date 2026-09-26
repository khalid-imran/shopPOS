<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_a_sale_creates_invoice_payments_and_deducts_stock(): void
    {
        $owner = $this->owner();
        $owner->shop->invoiceSetting->update(['prefix' => 'RS-', 'next_number' => 123]);
        $soap = $this->product($owner->shop, ['price' => 6000, 'cost_price' => 5000, 'stock_qty' => 10]);
        $dal = $this->product($owner->shop, ['price' => 13500, 'cost_price' => 12000, 'unit' => 'kg', 'stock_qty' => 5, 'barcode' => null]);

        $response = $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload([
            ['product_id' => $soap->id, 'qty' => 2],
            ['product_id' => $dal->id, 'qty' => 1.25],
        ], [
            'customer_mobile' => '01700000001',
            'payments' => [['method' => 'cash', 'amount' => 28875]],
            'tendered' => 30000,
        ]));

        // 2 x 60.00 + 1.25 x 135.00 = 120.00 + 168.75 = 288.75
        $response->assertCreated()
            ->assertJsonPath('invoice_no', 'RS-000123')
            ->assertJsonPath('total', 28875)
            ->assertJsonPath('change', 1125);

        $this->assertEquals(8, $soap->fresh()->stock_qty);
        $this->assertEquals(3.75, $dal->fresh()->stock_qty);
        $this->assertSame(2, StockMovement::withoutGlobalScopes()->where('type', 'sale')->count());
        $this->assertEquals(-1.25, StockMovement::withoutGlobalScopes()->where('product_id', $dal->id)->where('type', 'sale')->value('qty_change'));

        $sale = Sale::withoutGlobalScopes()->first();
        $this->assertSame(10000 + 15000, $sale->cost_total);
        $this->assertSame('RS-000124', $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload(
            [['product_id' => $soap->id, 'qty' => 1]], ['payments' => [['method' => 'card', 'amount' => 6000]]]
        ))->json('invoice_no'));
    }

    public function test_discounts_and_tax_follow_the_documented_rules(): void
    {
        $owner = $this->owner(['tax_rate' => 5]);
        $a = $this->product($owner->shop, ['price' => 10000]);
        $b = $this->product($owner->shop, ['price' => 5000, 'tax_rate' => 0]);

        $response = $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload([
            ['product_id' => $a->id, 'qty' => 3, 'discount_type' => 'percent', 'discount_value' => 10], // 300 - 30 = 270
            ['product_id' => $b->id, 'qty' => 1, 'discount_type' => 'fixed', 'discount_value' => 1000], // 50 - 10 = 40
        ], [
            'discount_type' => 'fixed', 'discount_value' => 3100, // 31 taka off 310 subtotal
            'payments' => [['method' => 'bkash', 'amount' => 29115, 'txn_ref' => 'ABC123']],
        ]));

        // Cart discount split 270:40 -> 27.00 / 4.00. Tax 5% on (270-27)=243 -> 12.15; line b tax 0.
        $response->assertCreated()
            ->assertJsonPath('subtotal', 31000)
            ->assertJsonPath('discount', 3100)
            ->assertJsonPath('tax', 1215)
            ->assertJsonPath('total', 29115);
    }

    public function test_online_sale_rejects_payments_that_do_not_match_total(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 10000]);

        $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload(
            [['product_id' => $p->id, 'qty' => 1]], ['payments' => [['method' => 'cash', 'amount' => 5000]]]
        ))->assertUnprocessable()->assertJsonValidationErrors('payments');

        $this->assertEquals(10, $p->fresh()->stock_qty, 'nothing is saved when the sale fails');
        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    public function test_resending_an_offline_sale_never_creates_a_duplicate(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 2000, 'stock_qty' => 1]);
        $payload = $this->salePayload([['product_id' => $p->id, 'qty' => 2]], [
            'offline' => true,
            'device_id' => 'dev-1',
            'temp_invoice_no' => 'OFF-DEV1-0001',
            'sold_at' => now()->subMinutes(30)->toIso8601String(),
            'payments' => [['method' => 'cash', 'amount' => 4000]],
        ]);

        $first = $this->actingAsOwner($owner)->postJson('/api/sales', $payload)->assertCreated();
        $second = $this->postJson('/api/sales', $payload)->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());
        // Stock goes negative rather than rejecting a sale that already happened offline.
        $this->assertEquals(-1, $p->fresh()->stock_qty);
        $this->getJson('/api/stock/issues')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $p->id);
        $this->getJson('/api/sales/find?code=OFF-DEV1-0001')->assertOk()->assertJsonPath('id', $first->json('id'));
    }

    public function test_invoice_lines_keep_a_snapshot_when_the_product_changes(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['title' => 'Old name', 'price' => 1000]);
        $sale = $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload(
            [['product_id' => $p->id, 'qty' => 1]], ['payments' => [['method' => 'cash', 'amount' => 1000]]]
        ))->json();

        $this->putJson("/api/products/{$p->id}", ['title' => 'New name', 'unit' => 'pcs', 'price' => 1500])->assertOk();

        $this->getJson("/api/sales/{$sale['id']}")
            ->assertJsonPath('items.0.title_snapshot', 'Old name')
            ->assertJsonPath('items.0.unit_price', 1000);
        $this->getJson("/api/products/{$p->id}")->assertJsonPath('price_changes.0.old_value', 1000)
            ->assertJsonPath('price_changes.0.new_value', 1500);
    }

    public function test_product_with_opening_stock_is_immediately_sellable(): void
    {
        $owner = $this->owner();
        $created = $this->actingAsOwner($owner)->postJson('/api/products', [
            'title' => 'Sunsilk Shampoo', 'unit' => 'pcs', 'price' => 29000, 'barcode' => '8901030000001', 'stock_qty' => 12,
        ])->assertCreated()->json();

        $this->assertNotEmpty($created['sku']);
        $this->getJson('/api/products/lookup?code=8901030000001')->assertOk()->assertJsonPath('id', $created['id']);
        $this->getJson('/api/pos/catalog')->assertJsonPath('products.0.stock_qty', 12);
        $this->getJson("/api/products/{$created['id']}")->assertJsonPath('movements.0.type', 'opening');
    }

    public function test_restock_and_adjustment_write_movements(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['stock_qty' => 3, 'cost_price' => 5000]);
        $this->actingAsOwner($owner);

        $this->postJson('/api/stock/restock', ['items' => [['product_id' => $p->id, 'qty' => 12, 'cost_price' => 5200]], 'note' => 'Supplier A'])
            ->assertCreated();
        $this->assertEquals(15, $p->fresh()->stock_qty);
        $this->assertSame(5200, $p->fresh()->cost_price);

        $this->postJson('/api/stock/adjust', ['product_id' => $p->id, 'mode' => 'subtract', 'qty' => 2, 'reason' => 'damaged'])
            ->assertCreated()->assertJsonPath('type', 'damaged');
        $this->postJson('/api/stock/adjust', ['product_id' => $p->id, 'mode' => 'set', 'qty' => 10, 'reason' => 'count_correction'])
            ->assertCreated()->assertJsonPath('qty_change', -3);
        $this->assertEquals(10, $p->fresh()->stock_qty);

        $this->postJson('/api/stock/adjust', ['product_id' => $p->id, 'mode' => 'add', 'qty' => 1.5, 'reason' => 'other'])
            ->assertUnprocessable();
    }

    public function test_invoice_numbers_are_never_reused_when_next_number_is_lowered(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 100]);
        $this->actingAsOwner($owner);
        $pay = fn () => $this->postJson('/api/sales', $this->salePayload([['product_id' => $p->id, 'qty' => 1]], [
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ]))->json('invoice_no');

        $first = $pay();
        $owner->shop->invoiceSetting->update(['next_number' => 1]);
        $second = $pay();

        $this->assertNotSame($first, $second);
        $this->assertSame(2, Sale::withoutGlobalScopes()->distinct('invoice_no')->count());
    }

    public function test_client_uuid_is_required(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop);
        $this->actingAsOwner($owner)->postJson('/api/sales', ['items' => [['product_id' => $p->id, 'qty' => 1]]])
            ->assertJsonValidationErrors('client_uuid');
        $this->assertTrue(Str::isUuid($this->salePayload([])['client_uuid']));
    }
}
