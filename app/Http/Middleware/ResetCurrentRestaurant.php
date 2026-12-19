<?php

namespace App\Http\Middleware;

use App\Support\CurrentRestaurant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResetCurrentRestaurant
{
    public function handle(Request $request, Closure $next): Response
    {
        app(CurrentRestaurant::class)->set(null);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        app(CurrentRestaurant::class)->set(null);
    }
}
