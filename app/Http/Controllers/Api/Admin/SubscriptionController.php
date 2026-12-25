<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\RestaurantAccess;
use App\Support\RestaurantUsage;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function show(Request $request)
    {
        $restaurantId = (int) app(CurrentRestaurant::class)->id();
        $restaurant = Restaurant::query()
            ->with('subscription.plan')
            ->findOrFail($restaurantId);
        $subscription = $restaurant->subscription;

        if ($subscription === null || $subscription->effectiveStatus() === 'expired') {
            return RestaurantAccess::subscriptionExpiredResponse();
        }

        $resource = new SubscriptionResource(
            $subscription,
            RestaurantUsage::forRestaurantId($restaurantId)
        );

        $response = response()->json([
            'data' => $resource->resolve($request),
        ]);

        return RestaurantAccess::applyGraceHeaders($response, $subscription);
    }
}
