<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Support\ProductCodes;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Ready-made product catalogues (100 products each) for demoing the app to a
 * customer. Used by the demo seeders, `php artisan demo:catalog` and the
 * operator admin panel. Loading is idempotent: products whose title already
 * exists in the shop are skipped.
 */
class DemoCatalog
{
    public const TYPES = [
        'grocery' => 'Grocery (100 products)',
        'cosmetics' => 'Cosmetics & beauty (100 products)',
        'general' => 'General store — household, stationery, electrical (100 products)',
    ];

    /** Typical cost as a share of the selling price, per shop type. */
    private const MARGIN = ['grocery' => [86, 92], 'cosmetics' => [70, 80], 'general' => [62, 75]];

    public function __construct(
        private StockService $stock,
        private SaleService $sales,
        private ReturnService $returns,
        private Tenant $tenant,
    ) {}

    /** @return array<string, array<int, array{0: string, 1: string, 2: string, 3: int}>> */
    public static function items(string $type): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException("Unknown demo catalogue [$type]. Use: ".implode(', ', array_keys(self::TYPES)));
        }

        return require database_path("seeders/catalogs/{$type}.php");
    }

    /**
     * @param  int  $salesDays  also generate this many days of sample sales (0 = catalogue only)
     * @return array{created: int, skipped: int, sales: int}
     */
    public function load(Shop $shop, string $type, int $salesDays = 0): array
    {
        $catalogue = self::items($type);
        $previous = $this->tenant->shop();
        $this->tenant->set($shop);

        try {
            [$products, $skipped] = DB::transaction(fn () => $this->createProducts($catalogue, $type, $salesDays > 0));

            $sales = 0;
            if ($salesDays > 0 && $products) {
                $sales = $this->history($shop, $type, $products, $salesDays);
                $this->settleStock($products);
            }

            return ['created' => count($products), 'skipped' => $skipped, 'sales' => $sales];
        } finally {
            $this->tenant->set($previous);
        }
    }

    /** @return array{0: array<int, array{id: int, target: float, unit: string}>, 1: int} */
    private function createProducts(array $catalogue, string $type, bool $withHistory): array
    {
        $existing = Product::pluck('title')->map(fn ($t) => mb_strtolower($t))->flip();
        $created = [];
        $skipped = 0;

        foreach ($catalogue as $categoryName => $items) {
            $category = Category::firstOrCreate(['name' => $categoryName]);

            foreach ($items as [$title, $brandName, $unit, $price]) {
                if ($existing->has(mb_strtolower($title))) {
                    $skipped++;
                    continue;
                }

                $seed = crc32($title);
                [$low, $high] = self::MARGIN[$type];
                $costPct = $low + $seed % ($high - $low + 1);
                $threshold = match (true) {
                    in_array($unit, Product::DECIMAL_UNITS, true) => 5,
                    $price >= 1000 => 2,
                    $price <= 60 => 10,
                    default => 5,
                };

                $product = Product::create([
                    'title' => $title,
                    'sku' => ProductCodes::sku(),
                    'barcode' => str_contains($title, '(loose)') ? null : ProductCodes::ean13(),
                    'category_id' => $category->id,
                    'brand_id' => Brand::firstOrCreate(['name' => $brandName])->id,
                    'unit' => $unit,
                    'price' => $price * 100,
                    'cost_price' => (int) round($price * $costPct), // paisa: price * 100 * pct / 100
                    'low_stock_threshold' => $threshold,
                    'description' => "{$brandName} · {$categoryName}",
                    ...self::demoOffer($seed, $price),
                ]);

                // Mostly healthy stock, a few low and a few out, so the dashboard has something to show.
                $bucket = $seed % 100;
                $target = match (true) {
                    $bucket < 4 => 0,
                    $bucket < 12 => max(1, $threshold - 1 - ($seed % max(1, $threshold - 1))),
                    default => $threshold * 2 + ($seed >> 8) % 60,
                };

                $opening = $withHistory ? $target + 1000 : $target; // history needs plenty; trimmed afterwards
                if ($opening > 0) {
                    $this->stock->move(Product::lockForUpdate()->find($product->id), 'opening', $opening, ['note' => 'Opening stock']);
                }

                $created[] = ['id' => $product->id, 'target' => (float) $target, 'unit' => $unit];
            }
        }

        return [$created, $skipped];
    }

    /** Roughly 1 in 9 products gets a % offer and 1 in 15 a taka-off offer, so demos show discounts at the POS. */
    public static function demoOffer(int $seed, int $priceTaka): array
    {
        if ($seed % 9 === 0) {
            return ['discount_type' => 'percent', 'discount_value' => [5, 10, 15][intdiv($seed, 9) % 3]];
        }
        if ($seed % 15 === 1 && $priceTaka >= 20) {
            return ['discount_type' => 'fixed', 'discount_value' => max(1, (int) round($priceTaka * 0.1)) * 100];
        }

        return ['discount_type' => null, 'discount_value' => 0];
    }

    private function history(Shop $shop, string $type, array $products, int $days): int
    {
        mt_srand(crc32($shop->id.$type));
        $count = 0;

        for ($day = $days; $day >= 0; $day--) {
            $perDay = $day === 0 ? mt_rand(3, 8) : mt_rand(8, 20);
            for ($n = 0; $n < $perDay; $n++) {
                $at = $shop->localNow()->startOfDay()->subDays($day)->addHours(mt_rand(9, 21))->addMinutes(mt_rand(0, 59));
                if ($at->isFuture()) {
                    $at = now()->subMinutes(mt_rand(5, 180));
                }

                $items = [];
                foreach ((array) array_rand($products, mt_rand(1, min(5, count($products)))) as $idx) {
                    $p = $products[$idx];
                    $items[] = ['product_id' => $p['id'], 'qty' => in_array($p['unit'], Product::DECIMAL_UNITS, true) ? mt_rand(1, 6) / 2 : mt_rand(1, 3)];
                }

                $roll = mt_rand(1, 10);
                $method = $roll <= 6 ? 'cash' : ($roll <= 8 ? 'bkash' : ($roll === 9 ? 'nagad' : 'card'));

                [$sale] = $this->sales->complete($shop, [
                    'client_uuid' => (string) Str::uuid(),
                    'offline' => true, // lets us back-date the sale via sold_at
                    'sold_at' => $at->toIso8601String(),
                    'items' => $items,
                    'discount_type' => mt_rand(1, 8) === 1 ? 'percent' : null,
                    'discount_value' => 5,
                    'customer_mobile' => mt_rand(1, 4) === 1 ? '017'.mt_rand(10000000, 99999999) : null,
                    // amount 0 + offline: the service settles the whole total on this method
                    'payments' => [['method' => $method, 'amount' => 0, 'txn_ref' => $method === 'cash' ? null : 'TX'.mt_rand(100000, 999999)]],
                ]);
                $sale->forceFill(['synced_offline' => false])->save();
                $count++;

                if (mt_rand(1, 30) === 1) {
                    $item = $sale->items()->first();
                    $this->returns->create($shop, $sale, [
                        'refund_method' => 'cash',
                        'offline' => true,
                        'returned_at' => $at->copy()->addHours(mt_rand(1, 20))->min(now())->toIso8601String(),
                        'items' => [[
                            'sale_item_id' => $item->id,
                            'qty' => min(1, $item->qty),
                            'reason' => mt_rand(0, 1) ? 'damaged' : 'changed_mind',
                            'resellable' => (bool) mt_rand(0, 1),
                        ]],
                    ]);
                }
            }
        }

        return $count;
    }

    /** After generating history, bring each product to its intended stock level. */
    private function settleStock(array $products): void
    {
        DB::transaction(function () use ($products) {
            foreach ($products as $p) {
                $product = Product::lockForUpdate()->find($p['id']);
                $diff = round($p['target'] - $product->stock_qty, 3);
                if ($diff != 0) {
                    $this->stock->move($product, 'adjustment', $diff, ['reason' => 'count_correction', 'note' => 'Stock count']);
                }
            }
        });
    }
}
