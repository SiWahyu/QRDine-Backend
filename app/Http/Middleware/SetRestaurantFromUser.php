<?php

namespace App\Http\Middleware;

use App\Support\CurrentRestaurant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetRestaurantFromUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->restaurant_id === null) {
            abort(403, 'User does not belong to a restaurant.');
        }

        app(CurrentRestaurant::class)->set((int) $user->restaurant_id);

        return $next($request);
    }
}
