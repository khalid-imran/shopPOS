<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use BelongsToShop;

    protected $fillable = [
        'invoice_no', 'client_uuid', 'device_id', 'temp_invoice_no', 'customer_name', 'customer_mobile',
        'subtotal', 'discount_type', 'discount_value', 'discount', 'tax', 'total', 'tendered', 'change',
        'cost_total', 'refunded_total', 'status', 'synced_offline', 'sold_at', 'business_date',
    ];

    protected $hidden = ['shop_id'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount_value' => 'float',
            'discount' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'tendered' => 'integer',
            'change' => 'integer',
            'cost_total' => 'integer',
            'refunded_total' => 'integer',
            'synced_offline' => 'boolean',
            'sold_at' => 'datetime',
            'business_date' => 'date:Y-m-d',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class)->latest('id');
    }
}
