<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\SaleItem;
use App\Services\StockService;
use App\Support\ProductCodes;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function __construct(private Tenant $tenant, private StockService $stock) {}

    public function index(Request $request)
    {
        $query = $this->filtered($request)->with(['thumbnail', 'category:id,name', 'brand:id,name']);

        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        match ($request->input('sort', 'name')) {
            'price' => $query->orderBy('price', $dir),
            'stock' => $query->orderBy('stock_qty', $dir),
            'updated' => $query->orderBy('updated_at', $request->input('dir', 'desc')),
            'best_selling' => $query->orderBy('sold_qty', 'desc'),
            default => $query->orderBy('title', $dir),
        };

        $page = $query->paginate(min((int) $request->input('per_page', 30), 100));
        $page->getCollection()->transform(fn (Product $p) => $this->present($p));

        return $page;
    }

    public function lookup(Request $request)
    {
        $code = trim((string) $request->input('code'));
        $product = $code === '' ? null : Product::where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', $code))->with('thumbnail')->first();

        return $product ? $this->present($product) : response()->json(['message' => __('Product not found')], 404);
    }

    public function codes()
    {
        return ['sku' => ProductCodes::sku(), 'barcode' => ProductCodes::ean13()];
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $product = DB::transaction(function () use ($data, $request) {
            $opening = (float) ($data['stock_qty'] ?? 0);
            $data['sku'] = $data['sku'] ?: ProductCodes::sku();
            $data['stock_qty'] = 0;
            $product = Product::create($data);

            if ($opening != 0) {
                $product = Product::lockForUpdate()->find($product->id);
                $this->stock->move($product, 'opening', $opening, ['note' => __('Opening stock')]);
            }

            $this->storeImages($product, $request->file('images', []));

            return $product;
        });

        return response()->json($this->present($product->fresh(['images', 'thumbnail', 'category', 'brand']), true), 201);
    }

    public function show(Product $product)
    {
        $product->load(['images', 'thumbnail', 'category:id,name', 'brand:id,name']);

        $since = $this->tenant->shop()->localNow()->subDays(29)->startOfDay();
        $sales = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.product_id', $product->id)
            ->where('sales.business_date', '>=', $since->toDateString())
            ->groupBy('sales.business_date')
            ->selectRaw('sales.business_date as d, SUM(sale_items.qty) as qty')
            ->pluck('qty', 'd');

        $series = [];
        for ($d = $since->copy(); $d->lte($this->tenant->shop()->localNow()); $d->addDay()) {
            $key = $d->toDateString();
            $series[] = ['date' => $key, 'qty' => (float) ($sales[$key] ?? $sales[$key.' 00:00:00'] ?? 0)];
        }

        return response()->json([
            ...$this->present($product, true),
            'movements' => $product->movements()->limit(100)->get(),
            'price_changes' => $product->priceChanges()->limit(50)->get(),
            'sales_30d' => $series,
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);
        unset($data['stock_qty']); // stock only changes through sales, returns, restock and adjustments

        DB::transaction(function () use ($product, $data) {
            foreach (['price', 'cost_price'] as $field) {
                if (array_key_exists($field, $data) && (int) $data[$field] !== $product->$field) {
                    PriceChange::create([
                        'product_id' => $product->id,
                        'field' => $field,
                        'old_value' => $product->$field,
                        'new_value' => (int) $data[$field],
                    ]);
                }
            }
            $data['sku'] = $data['sku'] ?: $product->sku;
            $product->update($data);
        });

        return $this->present($product->fresh(['images', 'thumbnail', 'category', 'brand']), true);
    }

    public function destroy(Product $product)
    {
        // Free the codes so they can be reused by a new product.
        $product->update(['barcode' => null, 'sku' => mb_substr($product->sku, 0, 40).'~del'.$product->id]);
        $product->delete();

        return response()->noContent();
    }

    public function addImages(Request $request, Product $product)
    {
        $request->validate([
            'images' => ['required', 'array', 'max:4'],
            'images.*' => ['image', 'max:5120'],
        ]);
        abort_if($product->images()->count() + count($request->file('images')) > 4, 422, __('A product can have up to 4 photos.'));

        $this->storeImages($product, $request->file('images'));
        $product->touch();

        return $product->images()->get();
    }

    public function deleteImage(Product $product, ProductImage $image)
    {
        abort_unless($image->product_id === $product->id, 404);
        Storage::disk('public')->delete($image->path);
        $image->delete();
        $product->touch();

        return $product->images()->get();
    }

    public function reorderImages(Request $request, Product $product)
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        foreach ($data['ids'] as $i => $id) {
            $product->images()->whereKey($id)->update(['sort_order' => $i]);
        }
        $product->touch();

        return $product->images()->get();
    }

    public function bulkStatus(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $count = Product::whereIn('id', $data['ids'])->update(['status' => $data['status'], 'updated_at' => now()]);

        return ['updated' => $count];
    }

    /** Compact list of every product for the POS / offline cache. Incremental with ?since=. */
    public function catalog(Request $request)
    {
        $since = $request->input('since');
        $query = Product::query()->with('thumbnail');
        if ($since) {
            $query->withTrashed()->where('updated_at', '>', \Illuminate\Support\Carbon::parse($since)->utc());
        }

        $products = $query->orderBy('id')->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'title' => $p->title,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'category_id' => $p->category_id,
            'brand_id' => $p->brand_id,
            'unit' => $p->unit,
            'price' => $p->price,
            'cost_price' => $p->cost_price,
            'discount_type' => $p->hasDiscount() ? $p->discount_type : null,
            'discount_value' => $p->hasDiscount() ? $p->discount_value : 0,
            'discounted_price' => $p->discountedPrice(),
            'stock_qty' => $p->stock_qty,
            'low_stock_threshold' => $p->low_stock_threshold,
            'tax_rate' => $p->effectiveTaxRate(),
            'status' => $p->status,
            'sold_qty' => $p->sold_qty,
            'thumb' => $p->thumbnail?->url,
            'updated_at' => $p->updated_at?->toIso8601String(),
            'deleted' => $p->trashed(),
        ]);

        return [
            'products' => $products,
            'categories' => \App\Models\Category::orderBy('name')->get(['id', 'name']),
            'brands' => \App\Models\Brand::orderBy('name')->get(['id', 'name']),
            'server_time' => now()->toIso8601String(),
            'full' => ! $since,
        ];
    }

    public function stockIssues()
    {
        return Product::where('stock_qty', '<', 0)->with('thumbnail')->orderBy('stock_qty')->get()
            ->map(fn (Product $p) => $this->present($p));
    }

    private function filtered(Request $request)
    {
        $status = $request->input('status', 'all');

        return Product::query()
            ->search($request->input('q'))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->input('category_id')))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->input('brand_id')))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $status))
            ->stockStatus($request->input('stock'));
    }

    public function filteredForExport(Request $request)
    {
        return $this->filtered($request)->with(['category:id,name', 'brand:id,name'])->orderBy('title');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $shopId = $this->tenant->id();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('shop_id', $shopId)->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('shop_id', $shopId)->ignore($product?->id)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('shop_id', $shopId)],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->where('shop_id', $shopId)],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'price' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'cost_price' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'discount_type' => ['nullable', Rule::in(Product::DISCOUNT_TYPES)],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'stock_qty' => ['nullable', 'numeric', 'min:-1000000', 'max:100000000'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['image', 'max:5120'],
        ]);

        unset($data['images']);
        if (! $product) {
            $data['cost_price'] = $data['cost_price'] ?? 0;
            $data['low_stock_threshold'] = $data['low_stock_threshold'] ?? 0;
            $data['status'] = $data['status'] ?? 'active';
        } else {
            foreach (['cost_price', 'low_stock_threshold', 'status'] as $key) {
                if (array_key_exists($key, $data) && $data[$key] === null) {
                    unset($data[$key]);
                }
            }
        }
        $data['barcode'] = ($data['barcode'] ?? null) ?: null;
        $data['sku'] = trim((string) ($data['sku'] ?? ''));

        if (! $product || array_key_exists('discount_type', $data) || array_key_exists('discount_value', $data)) {
            $this->normaliseDiscount($data, $product);
        }

        return $data;
    }

    /** Fixed discounts are paisa off per unit (never more than the price); percent is 0–100. No value = no discount. */
    private function normaliseDiscount(array &$data, ?Product $product): void
    {
        $type = $data['discount_type'] ?? null;
        $value = (float) ($data['discount_value'] ?? 0);
        $price = (int) ($data['price'] ?? $product?->price ?? 0);

        if (! $type || $value <= 0) {
            $data['discount_type'] = null;
            $data['discount_value'] = 0;

            return;
        }

        if ($type === 'percent' && $value > 100) {
            throw ValidationException::withMessages(['discount_value' => __('A percentage discount cannot be more than 100%.')]);
        }
        if ($type === 'fixed') {
            $value = (int) round($value);
            if ($value > $price) {
                throw ValidationException::withMessages(['discount_value' => __('The discount cannot be more than the selling price.')]);
            }
        }

        $data['discount_type'] = $type;
        $data['discount_value'] = $type === 'percent' ? round($value, 2) : $value;
    }

    private function storeImages(Product $product, array $files): void
    {
        $order = (int) $product->images()->max('sort_order');
        $hasImages = $product->images()->exists();
        foreach (array_slice($files, 0, 4) as $file) {
            $product->images()->create([
                'path' => $file->store("products/{$this->tenant->id()}", 'public'),
                'sort_order' => $hasImages ? ++$order : $order++,
            ]);
            $hasImages = true;
        }
    }

    private function present(Product $p, bool $full = false): array
    {
        $data = [
            'id' => $p->id,
            'title' => $p->title,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'category_id' => $p->category_id,
            'brand_id' => $p->brand_id,
            'category' => $p->relationLoaded('category') ? $p->category?->name : null,
            'brand' => $p->relationLoaded('brand') ? $p->brand?->name : null,
            'unit' => $p->unit,
            'price' => $p->price,
            'cost_price' => $p->cost_price,
            'discount_type' => $p->hasDiscount() ? $p->discount_type : null,
            'discount_value' => $p->hasDiscount() ? $p->discount_value : 0,
            'discounted_price' => $p->discountedPrice(),
            'stock_qty' => $p->stock_qty,
            'low_stock_threshold' => $p->low_stock_threshold,
            'tax_rate' => $p->tax_rate,
            'effective_tax_rate' => $p->effectiveTaxRate(),
            'status' => $p->status,
            'stock_status' => $p->stockStatus(),
            'sold_qty' => $p->sold_qty,
            'last_sold_at' => $p->last_sold_at?->toIso8601String(),
            'thumb' => $p->thumbnail?->url,
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];

        if ($full) {
            $data['description'] = $p->description;
            $data['images'] = $p->images;
        }

        return $data;
    }
}
