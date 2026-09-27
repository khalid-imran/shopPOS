<?php

use App\Http\Middleware\EnsureShopContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias(['shop' => EnsureShopContext::class]);

        // The tenant must be active before route-model binding resolves {product} etc.,
        // otherwise another shop's record could be bound by id.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureShopContext::class);

        $middleware->redirectGuestsTo(fn ($request) => $request->is('admin', 'admin/*') ? route('admin.login') : '/shop/login');
        $middleware->redirectUsersTo(fn ($request) => $request->is('admin', 'admin/*') ? route('admin.dashboard') : '/shop');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
