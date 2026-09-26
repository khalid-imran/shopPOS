<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    use BelongsToShop;

    public const REASONS = ['damaged', 'wrong_item', 'changed_mind', 'expired', 'other'];

    protected $fillable = [
        'return_id', 'sale_item_id', 'product_id', 'qty', 'reason', 'reason_note', 'resellable', 'amount', 'cost',
    ];

    protected $hidden = ['shop_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['qty' => 'float', 'resellable' => 'boolean', 'amount' => 'integer', 'cost' => 'integer'];
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}
