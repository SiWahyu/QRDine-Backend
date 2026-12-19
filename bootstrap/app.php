<?php

use Illuminate\Foundation\Application;
use App\Http\Middleware\ResetCurrentRestaurant;
use App\Http\Middleware\SetRestaurantFromTable;
use App\Http\Middleware\SetRestaurantFromUser;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Auth\AuthenticationException;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__ . '/../routes/channels.php',
        ['middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ResetCurrentRestaurant::class);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'tenant.user' => SetRestaurantFromUser::class,
            'tenant.table' => SetRestaurantFromTable::class,
        ]);

        $middleware->prependToPriorityList(SubstituteBindings::class, SetRestaurantFromUser::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetRestaurantFromTable::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*'),
        );
    })->create();
