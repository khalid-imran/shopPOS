<?php

namespace App\Providers;

use App\Models\SaleReturn;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        Route::model('return', SaleReturn::class);

        // Behind a proxy / Cloudflare PHP often sees plain http, so redirects (admin login, demo)
        // would point at http:// and lose the session cookie. Build every URL with APP_URL's scheme.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request) {
            $key = mb_strtolower((string) $request->input('login', $request->input('email'))).'|'.$request->ip();

            return [Limit::perMinute(5)->by($key), Limit::perMinute(30)->by($request->ip())];
        });

        // Public landing-page form: stop floods without bothering real visitors.
        RateLimiter::for('enquiries', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);
    }
}
