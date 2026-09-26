<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

class PriceChange extends Model
{
    use BelongsToShop;

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'field', 'old_value', 'new_value'];

    protected $hidden = ['shop_id'];

    protected function casts(): array
    {
        return ['old_value' => 'integer', 'new_value' => 'integer', 'created_at' => 'datetime'];
    }
}
