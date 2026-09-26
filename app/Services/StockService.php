<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;

/**
 * The only place product stock is changed. Every change writes a stock_movement
 * so the current stock can always be explained. Callers must run inside a DB
 * transaction and pass a product fetched with lockForUpdate().
 */
class StockService
{
    public function move(Product $product, string $type, float $change, array $attributes = []): StockMovement
    {
        $after = round($product->stock_qty + $change, 3);
        $product->stock_qty = $after;
        $product->save();

        return StockMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'qty_change' => round($change, 3),
            'stock_after' => $after,
            'ref_type' => $attributes['ref_type'] ?? null,
            'ref_id' => $attributes['ref_id'] ?? null,
            'reason' => $attributes['reason'] ?? null,
            'note' => $attributes['note'] ?? null,
        ]);
    }

    /** Record an event that does not change sellable stock (e.g. a non-resellable return). */
    public function record(Product $product, string $type, array $attributes = []): StockMovement
    {
        return StockMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'qty_change' => 0,
            'stock_after' => $product->stock_qty,
            'ref_type' => $attributes['ref_type'] ?? null,
            'ref_id' => $attributes['ref_id'] ?? null,
            'reason' => $attributes['reason'] ?? null,
            'note' => $attributes['note'] ?? null,
        ]);
    }
}
