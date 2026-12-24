<?php

namespace App\Http\Middleware;

use App\Models\Restaurant;
use App\Models\Table;
use App\Support\CurrentRestaurant;
use App\Support\RestaurantAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetRestaurantFromTable
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->route('token');

        $table = Table::withoutGlobalScopes()
            ->where('token', $token)
            ->first();

        if (! $table) {
            abort(404, 'Table not found.');
        }

        $restaurant = Restaurant::find($table->restaurant_id);

        if (! $restaurant || ! $restaurant->is_active) {
            return RestaurantAccess::inactiveResponse('Restoran sedang tidak aktif');
        }

        app(CurrentRestaurant::class)->set((int) $table->restaurant_id);
        $request->attributes->set('table', $table);

        return $next($request);
    }
}