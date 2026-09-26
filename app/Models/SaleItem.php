<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    use BelongsToShop;

    protected $fillable = [
        'sale_id', 'product_id', 'title_snapshot', 'unit', 'qty', 'unit_price', 'cost_price',
        'discount_type', 'discount_value', 'discount', 'line_total', 'cart_discount_share', 'tax_rate',
        'tax', 'net_total', 'returned_qty', 'refunded_amount', 'category_id', 'brand_id',
    ];

    protected $hidden = ['shop_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'unit_price' => 'integer',
            'cost_price' => 'integer',
            'discount_value' => 'float',
            'discount' => 'integer',
            'line_total' => 'integer',
            'cart_discount_share' => 'integer',
            'tax_rate' => 'float',
            'tax' => 'integer',
            'net_total' => 'integer',
            'returned_qty' => 'float',
            'refunded_amount' => 'integer',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function returnableQty(): float
    {
        return round($this->qty - $this->returned_qty, 3);
    }
}
