<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use App\Services\CartCalculator;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToShop, SoftDeletes;

    public const UNITS = ['pcs', 'kg', 'g', 'litre', 'pack', 'dozen'];

    public const DECIMAL_UNITS = ['kg', 'litre'];

    /** fixed: discount_value is paisa off per unit; percent: discount_value is a percentage. */
    public const DISCOUNT_TYPES = ['fixed', 'percent'];

    protected $fillable = [
        'title', 'sku', 'barcode', 'category_id', 'brand_id', 'unit', 'price', 'cost_price', 'discount_type', 'discount_value',
        'stock_qty', 'low_stock_threshold', 'tax_rate', 'description', 'status',
    ];

    protected $hidden = ['shop_id'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost_price' => 'integer',
            'discount_value' => 'float',
            'stock_qty' => 'float',
            'low_stock_threshold' => 'float',
            'tax_rate' => 'float',
            'sold_qty' => 'float',
            'last_sold_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function thumbnail(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany(['sort_order' => 'min', 'id' => 'min']);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(PriceChange::class)->latest('id');
    }

    public function hasDiscount(): bool
    {
        return in_array($this->discount_type, self::DISCOUNT_TYPES, true) && $this->discount_value > 0;
    }

    /** Discounted price of one unit (paisa), using the same rounding as the POS. */
    public function discountedPrice(): int
    {
        if (! $this->hasDiscount()) {
            return $this->price;
        }

        return $this->price - CartCalculator::discount($this->price, $this->discount_type, $this->discount_value);
    }

    public function allowsDecimalQty(): bool
    {
        return in_array($this->unit, self::DECIMAL_UNITS, true);
    }

    /** Tax/VAT % used at the POS: the product's own rate, or the shop default. */
    public function effectiveTaxRate(): float
    {
        return $this->tax_rate ?? (float) (app(Tenant::class)->shop()?->tax_rate ?? $this->shop?->tax_rate ?? 0);
    }

    public function stockStatus(): string
    {
        if ($this->stock_qty <= 0) {
            return 'out';
        }

        return $this->stock_qty <= $this->low_stock_threshold ? 'low' : 'ok';
    }

    public function scopeStockStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'out' => $query->where('stock_qty', '<=', 0),
            'low' => $query->where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'low_stock_threshold'),
            'in' => $query->where('stock_qty', '>', 0),
            'ok' => $query->whereColumn('stock_qty', '>', 'low_stock_threshold')->where('stock_qty', '>', 0),
            default => $query,
        };
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('title', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "{$term}%")
                ->orWhere('barcode', $term);
        });
    }
}
