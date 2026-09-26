<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

class DailySummary extends Model
{
    use BelongsToShop;

    protected $fillable = ['shop_id', 'date', 'gross_sales', 'returns_total', 'returns_count', 'net_sales', 'cost', 'invoice_count'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'gross_sales' => 'integer',
            'returns_total' => 'integer',
            'returns_count' => 'integer',
            'net_sales' => 'integer',
            'cost' => 'integer',
            'invoice_count' => 'integer',
        ];
    }
}
