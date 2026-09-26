<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

class InvoiceSetting extends Model
{
    use BelongsToShop;

    protected $fillable = [
        'paper_size', 'prefix', 'next_number', 'show_logo', 'show_address', 'show_phone',
        'show_tax', 'show_qr', 'header_text', 'footer_text',
    ];

    protected $hidden = ['shop_id', 'created_at', 'updated_at', 'next_return_number'];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
            'next_return_number' => 'integer',
            'show_logo' => 'boolean',
            'show_address' => 'boolean',
            'show_phone' => 'boolean',
            'show_tax' => 'boolean',
            'show_qr' => 'boolean',
        ];
    }
}
