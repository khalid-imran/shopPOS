<?php

namespace Tests;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function owner(array $shopAttributes = []): User
    {
        $shop = Shop::factory()->create($shopAttributes);

        return User::factory()->create(['shop_id' => $shop->id]);
    }

    protected function actingAsOwner(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    /** Run $callback with $shop as the active tenant (as the API middleware would). */
    protected function inShop(Shop $shop, callable $callback): mixed
    {
        $tenant = app(Tenant::class);
        $previous = $tenant->shop();
        $tenant->set($shop);
        try {
            return $callback();
        } finally {
            $tenant->set($previous);
        }
    }

    protected function product(Shop $shop, array $attributes = []): Product
    {
        return $this->inShop($shop, function () use ($attributes) {
            $stock = $attributes['stock_qty'] ?? 10;
            unset($attributes['stock_qty']);
            $product = Product::create(array_merge([
                'title' => 'Product '.Str::random(5),
                'sku' => 'SKU-'.Str::random(8),
                'barcode' => (string) random_int(1000000000000, 9999999999999),
                'unit' => 'pcs',
                'price' => 10000,
                'cost_price' => 8000,
                'low_stock_threshold' => 2,
            ], $attributes));
            app(\App\Services\StockService::class)->move($product, 'opening', $stock);

            return $product->fresh();
        });
    }

    protected function salePayload(array $items, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => (string) Str::uuid(),
            'items' => $items,
        ], $overrides);
    }
}
