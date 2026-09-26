<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends Model
{
    use BelongsToShop;

    protected $table = 'returns';

    protected $fillable = [
        'return_no', 'client_uuid', 'sale_id', 'refund_total', 'cost_total', 'refund_method',
        'exchange_sale_id', 'note', 'returned_at', 'business_date',
    ];

    protected $hidden = ['shop_id'];

    protected function casts(): array
    {
        return [
            'refund_total' => 'integer',
            'cost_total' => 'integer',
            'returned_at' => 'datetime',
            'business_date' => 'date:Y-m-d',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function exchangeSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'exchange_sale_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'return_id');
    }
}
