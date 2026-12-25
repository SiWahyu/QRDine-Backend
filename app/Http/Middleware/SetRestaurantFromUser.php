<?php

namespace App\Http\Middleware;

use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\RestaurantAccess;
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

        $restaurant = Restaurant::query()
            ->with('subscription.plan')
            ->find($user->restaurant_id);

        if (! $restaurant || ! $restaurant->is_active) {
            return RestaurantAccess::inactiveResponse('Restoran tidak aktif');
        }

        $subscription = $restaurant->subscription;

        if ($subscription === null || $subscription->effectiveStatus() === 'expired') {
            return RestaurantAccess::subscriptionExpiredResponse();
        }

        app(CurrentRestaurant::class)->set((int) $user->restaurant_id);

        $response = $next($request);

        return RestaurantAccess::applyGraceHeaders($response, $subscription);
    }
}
