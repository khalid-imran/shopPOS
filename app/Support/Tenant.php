<?php

namespace App\Support;

use App\Models\Shop;

/**
 * Holds the shop the current request is acting for. Set by the EnsureShopContext
 * middleware from the authenticated owner; every BelongsToShop model scopes to it.
 */
class Tenant
{
    private ?Shop $shop = null;

    public function set(?Shop $shop): void
    {
        $this->shop = $shop;
    }

    public function shop(): ?Shop
    {
        return $this->shop;
    }

    public function id(): ?int
    {
        return $this->shop?->id;
    }

    public function check(): bool
    {
        return $this->shop !== null;
    }
}
