<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToShop;

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'type', 'qty_change', 'stock_after', 'ref_type', 'ref_id', 'reason', 'note'];

    protected $hidden = ['shop_id'];

    protected function casts(): array
    {
        return ['qty_change' => 'float', 'stock_after' => 'float', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
