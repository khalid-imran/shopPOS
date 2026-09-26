<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToShop;

    public const METHODS = ['cash', 'card', 'bkash', 'nagad', 'rocket'];

    public const MOBILE_BANKING = ['bkash', 'nagad', 'rocket'];

    protected $fillable = ['sale_id', 'return_id', 'method', 'amount', 'txn_ref'];

    protected $hidden = ['shop_id', 'updated_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
