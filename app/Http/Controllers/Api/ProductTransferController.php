<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use App\Support\ProductCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV import / export of the product list. Money columns are in taka in the file. */
class ProductTransferController extends Controller
{
    private const COLUMNS = [
        'title', 'sku', 'barcode', 'category', 'brand', 'unit', 'price', 'cost_price',
        'stock', 'low_stock_threshold', 'tax_rate', 'description', 'status', 'discount_type', 'discount',
    ];

    public function export(Request $request, ProductController $products): StreamedResponse
    {
        $query = $products->filteredForExport($request);
        $filename = 'products-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bangla correctly
            fputcsv($out, self::COLUMNS);
            $query->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $p) {
                    fputcsv($out, [
                        $p->title, $p->sku, $p->barcode, $p->category?->name, $p->brand?->name, $p->unit,
                        number_format($p->price / 100, 2, '.', ''), number_format($p->cost_price / 100, 2, '.', ''),
                        $p->stock_qty, $p->low_stock_threshold, $p->tax_rate, $p->description, $p->status,
                        $p->hasDiscount() ? $p->discount_type : '',
                        $p->hasDiscount() ? ($p->discount_type === 'fixed' ? number_format($p->discount_value / 100, 2, '.', '') : $p->discount_value) : '',
                    ]);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['Lux Soap 100g', '', '8941100500019', 'Toiletries', 'Lux', 'pcs', '45', '38', '24', '5', '', '', 'active', 'percent', '10']);
            fclose($out);
        }, 'products-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Creates new products or updates existing ones matched by SKU (or barcode). */
    public function import(Request $request, StockService $stock)
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle);
        if (! $header) {
            return response()->json(['message' => __('The file is empty.')], 422);
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        if (! in_array('title', $header, true) || ! in_array('price', $header, true)) {
            return response()->json(['message' => __('The file must have at least "title" and "price" columns.')], 422);
        }

        $created = $updated = 0;
        $errors = [];
        $categories = Category::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $brands = Brand::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
            $title = trim((string) ($r['title'] ?? ''));
            if ($title === '' || ! is_numeric($r['price'] ?? null)) {
                $errors[] = ['line' => $line, 'message' => __('Title and a numeric price are required.')];
                continue;
            }

            try {
                DB::transaction(function () use ($r, $title, $stock, &$created, &$updated, &$categories, &$brands) {
                    $unit = in_array($r['unit'] ?? '', Product::UNITS, true) ? $r['unit'] : 'pcs';
                    $attrs = [
                        'title' => $title,
                        'barcode' => trim((string) ($r['barcode'] ?? '')) ?: null,
                        'unit' => $unit,
                        'price' => (int) round(((float) $r['price']) * 100),
                        'cost_price' => (int) round(((float) ($r['cost_price'] ?? 0)) * 100),
                        'low_stock_threshold' => (float) ($r['low_stock_threshold'] ?? 0),
                        'tax_rate' => is_numeric($r['tax_rate'] ?? null) ? (float) $r['tax_rate'] : null,
                        'description' => $r['description'] ?? null,
                        'status' => ($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                        ...(array_key_exists('discount_type', $r) ? $this->discount($r) : []), // older files without the column keep existing discounts
                        'category_id' => $this->resolve($categories, Category::class, $r['category'] ?? null),
                        'brand_id' => $this->resolve($brands, Brand::class, $r['brand'] ?? null),
                    ];

                    $sku = trim((string) ($r['sku'] ?? ''));
                    $product = $sku !== '' ? Product::where('sku', $sku)->first() : null;
                    if (! $product && $attrs['barcode']) {
                        $product = Product::where('barcode', $attrs['barcode'])->first();
                    }

                    if ($product) {
                        $product->update($attrs);
                        $updated++;

                        return;
                    }

                    $product = Product::create([...$attrs, 'sku' => $sku ?: ProductCodes::sku(), 'stock_qty' => 0]);
                    $opening = (float) ($r['stock'] ?? 0);
                    if ($opening != 0) {
                        $stock->move(Product::lockForUpdate()->find($product->id), 'opening', $opening, ['note' => 'CSV import']);
                    }
                    $created++;
                });
            } catch (\Throwable $e) {
                $errors[] = ['line' => $line, 'message' => str_contains($e->getMessage(), 'Duplicate') ? __('Duplicate SKU or barcode.') : $e->getMessage()];
            }
        }
        fclose($handle);

        return ['created' => $created, 'updated' => $updated, 'errors' => array_slice($errors, 0, 50)];
    }

    /** discount_type = fixed (taka off per unit) or percent; blank = no discount. */
    private function discount(array $r): array
    {
        $type = strtolower(trim((string) ($r['discount_type'] ?? '')));
        $value = (float) ($r['discount'] ?? 0);
        if (! in_array($type, Product::DISCOUNT_TYPES, true) || $value <= 0) {
            return ['discount_type' => null, 'discount_value' => 0];
        }
        $price = (int) round(((float) $r['price']) * 100);

        return $type === 'percent'
            ? ['discount_type' => 'percent', 'discount_value' => min(100, round($value, 2))]
            : ['discount_type' => 'fixed', 'discount_value' => min($price, (int) round($value * 100))];
    }

    private function resolve(&$cache, string $model, ?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $key = mb_strtolower($name);
        if (! isset($cache[$key])) {
            $cache[$key] = $model::create(['name' => $name])->id;
        }

        return $cache[$key];
    }
}
