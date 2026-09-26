<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriceChange;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public const ADJUST_REASONS = ['damaged', 'expired', 'lost', 'count_correction', 'other'];

    public function __construct(private StockService $stock) {}

    /** Stock in: one or more products received, optionally with a new cost price. */
    public function restock(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'items.*.cost_price' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $moved = DB::transaction(function () use ($data) {
            $ids = collect($data['items'])->pluck('product_id')->unique()->sort()->values();
            $products = Product::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $out = [];

            foreach ($data['items'] as $i => $item) {
                $product = $products->get($item['product_id']);
                if (! $product) {
                    throw ValidationException::withMessages(["items.$i.product_id" => __('Product not found')]);
                }
                $this->assertQtyForUnit($product, (float) $item['qty'], "items.$i.qty");

                if (isset($item['cost_price']) && (int) $item['cost_price'] !== $product->cost_price) {
                    PriceChange::create([
                        'product_id' => $product->id, 'field' => 'cost_price',
                        'old_value' => $product->cost_price, 'new_value' => (int) $item['cost_price'],
                    ]);
                    $product->cost_price = (int) $item['cost_price'];
                }

                $out[] = $this->stock->move($product, 'restock', (float) $item['qty'], [
                    'ref_type' => 'restock',
                    'note' => $data['note'] ?? null,
                ]);
            }

            return $out;
        });

        return response()->json(['movements' => $moved], 201);
    }

    /** Adjustment: set a new count, or add / subtract with a reason. */
    public function adjust(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'mode' => ['required', Rule::in(['set', 'add', 'subtract'])],
            'qty' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'reason' => ['required', Rule::in(self::ADJUST_REASONS)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $movement = DB::transaction(function () use ($data) {
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            $qty = (float) $data['qty'];
            $this->assertQtyForUnit($product, $qty, 'qty');

            $change = match ($data['mode']) {
                'set' => round($qty - $product->stock_qty, 3),
                'add' => $qty,
                'subtract' => -$qty,
            };
            if ($change == 0) {
                throw ValidationException::withMessages(['qty' => __('Stock is already at this level.')]);
            }

            $type = in_array($data['reason'], ['damaged', 'expired'], true) && $change < 0 ? 'damaged' : 'adjustment';

            return $this->stock->move($product, $type, $change, [
                'ref_type' => 'adjustment',
                'reason' => $data['reason'],
                'note' => $data['note'] ?? null,
            ]);
        });

        return response()->json($movement->load('product:id,title,stock_qty,unit'), 201);
    }

    private function assertQtyForUnit(Product $product, float $qty, string $key): void
    {
        if (! $product->allowsDecimalQty() && floor($qty) != $qty) {
            throw ValidationException::withMessages([$key => __('":title" is sold in whole units.', ['title' => $product->title])]);
        }
    }
}
