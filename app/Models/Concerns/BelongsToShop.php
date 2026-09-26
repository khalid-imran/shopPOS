<?php

namespace App\Models\Concerns;

use App\Models\Shop;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Server-side tenant separation: while a tenant is active every query is
 * constrained to its shop_id and every new row is stamped with it.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $query) {
            $tenant = app(Tenant::class);
            if ($tenant->check()) {
                $query->where($query->getModel()->qualifyColumn('shop_id'), $tenant->id());
            }
        });

        static::creating(function ($model) {
            $tenant = app(Tenant::class);
            if ($tenant->check()) {
                $model->shop_id = $tenant->id();
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
