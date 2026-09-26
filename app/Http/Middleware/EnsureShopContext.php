<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Activates the tenant for the authenticated owner and blocks deactivated
 * shops/users. Every shop API route runs behind this.
 */
class EnsureShopContext
{
    public function __construct(private Tenant $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $shop = $user?->shop;

        if (! $user || ! $shop || ! $user->isActive() || ! $shop->isActive()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json(['message' => __('This shop account is not active. Please contact support.'), 'code' => 'shop_inactive'], 403);
        }

        $this->tenant->set($shop);

        return $next($request);
    }
}
