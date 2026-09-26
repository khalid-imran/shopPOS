<?php

namespace Tests\Feature;

use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnTest extends TestCase
{
    use RefreshDatabase;

    private function sell($owner, array $items, array $extra = []): array
    {
        return $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload($items, $extra))->assertCreated()->json();
    }

    public function test_partial_returns_restock_only_resellable_items_and_refund_price_paid(): void
    {
        $owner = $this->owner();
        $owner->shop->invoiceSetting->update(['prefix' => 'RS-']);
        $soap = $this->product($owner->shop, ['price' => 6000, 'stock_qty' => 10]);

        // 3 soaps at 60 = 180, 10% cart discount -> 162 paid (54 per unit).
        $sale = $this->sell($owner, [['product_id' => $soap->id, 'qty' => 3]], [
            'discount_type' => 'percent', 'discount_value' => 10,
            'payments' => [['method' => 'cash', 'amount' => 16200]],
        ]);
        $this->assertEquals(7, $soap->fresh()->stock_qty);
        $itemId = $sale['items'][0]['id'];

        $resellable = $this->postJson('/api/returns', [
            'sale_id' => $sale['id'], 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $itemId, 'qty' => 1, 'reason' => 'changed_mind', 'resellable' => true]],
        ])->assertCreated();
        $resellable->assertJsonPath('refund_total', 5400)->assertJsonPath('return_no', 'RS-R-000001');
        $this->assertEquals(8, $soap->fresh()->stock_qty);

        $damaged = $this->postJson('/api/returns', [
            'sale_id' => $sale['id'], 'refund_method' => 'original',
            'items' => [['sale_item_id' => $itemId, 'qty' => 1, 'reason' => 'damaged', 'resellable' => false]],
        ])->assertCreated();
        $damaged->assertJsonPath('refund_total', 5400);
        $this->assertEquals(8, $soap->fresh()->stock_qty, 'not-resellable returns do not increase stock');
        $this->assertTrue(StockMovement::withoutGlobalScopes()->where('type', 'damaged')->where('qty_change', 0)->exists());

        $this->getJson("/api/sales/{$sale['id']}")
            ->assertJsonPath('status', 'partially_returned')
            ->assertJsonPath('items.0.returnable_qty', 1)
            ->assertJsonCount(2, 'returns');

        // Cannot return more than was sold.
        $this->postJson('/api/returns', [
            'sale_id' => $sale['id'], 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $itemId, 'qty' => 2, 'reason' => 'other', 'resellable' => true]],
        ])->assertUnprocessable();

        // The last unit absorbs rounding so the total refund equals exactly what was paid.
        $this->postJson('/api/returns', [
            'sale_id' => $sale['id'], 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $itemId, 'qty' => 1, 'reason' => 'expired', 'resellable' => true]],
        ])->assertCreated()->assertJsonPath('refund_total', 5400);
        $this->getJson("/api/sales/{$sale['id']}")->assertJsonPath('status', 'returned')->assertJsonPath('refunded_total', 16200);
    }

    public function test_refund_rounding_never_exceeds_amount_paid(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 1000]);
        // 3 x 10.00 = 30.00, minus 10.00 fixed = 20.00 -> 6.67 / 6.67 / 6.66
        $sale = $this->sell($owner, [['product_id' => $p->id, 'qty' => 3, 'discount_type' => 'fixed', 'discount_value' => 1000]], [
            'payments' => [['method' => 'cash', 'amount' => 2000]],
        ]);
        $itemId = $sale['items'][0]['id'];
        $total = 0;
        foreach ([1, 1, 1] as $qty) {
            $total += $this->postJson('/api/returns', [
                'sale_id' => $sale['id'], 'refund_method' => 'cash',
                'items' => [['sale_item_id' => $itemId, 'qty' => $qty, 'reason' => 'other', 'resellable' => true]],
            ])->assertCreated()->json('refund_total');
        }
        $this->assertSame(2000, $total);
    }

    public function test_exchange_applies_returned_value_as_credit(): void
    {
        $owner = $this->owner();
        $shirt = $this->product($owner->shop, ['price' => 50000, 'stock_qty' => 5]);
        $bigger = $this->product($owner->shop, ['price' => 65000, 'stock_qty' => 5]);
        $sale = $this->sell($owner, [['product_id' => $shirt->id, 'qty' => 1]], ['payments' => [['method' => 'cash', 'amount' => 50000]]]);

        $response = $this->postJson('/api/returns', [
            'sale_id' => $sale['id'],
            'refund_method' => 'exchange',
            'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 1, 'reason' => 'wrong_item', 'resellable' => true]],
            'exchange_sale' => [
                'client_uuid' => (string) Str::uuid(),
                'items' => [['product_id' => $bigger->id, 'qty' => 1]],
                'payments' => [['method' => 'cash', 'amount' => 15000]], // customer pays the difference
            ],
        ])->assertCreated();

        $response->assertJsonPath('refund_total', 50000)->assertJsonPath('exchange_sale.total', 65000);
        $this->assertEquals(5, $shirt->fresh()->stock_qty);
        $this->assertEquals(4, $bigger->fresh()->stock_qty);

        $methods = collect($response->json('exchange_sale.payments'))->pluck('amount', 'method');
        $this->assertSame(50000, $methods['exchange']);
        $this->assertSame(15000, $methods['cash']);
    }

    public function test_offline_return_is_idempotent(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 1000]);
        $sale = $this->sell($owner, [['product_id' => $p->id, 'qty' => 2]], ['payments' => [['method' => 'cash', 'amount' => 2000]]]);
        $payload = [
            'sale_id' => $sale['id'], 'refund_method' => 'cash', 'client_uuid' => (string) Str::uuid(), 'offline' => true,
            'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 1, 'reason' => 'damaged', 'resellable' => true]],
        ];
        $a = $this->postJson('/api/returns', $payload)->assertCreated()->json('id');
        $b = $this->postJson('/api/returns', $payload)->json('id');
        $this->assertSame($a, $b);
        $this->assertEquals(9, $p->fresh()->stock_qty);
    }
}
