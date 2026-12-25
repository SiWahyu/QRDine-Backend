<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Support\RestaurantAccess;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function me(Request $request)
    {
        $user = $request->user();

        if (RestaurantAccess::isInactiveForStaff($user)) {
            return RestaurantAccess::inactiveResponse();
        }

        $subscription = null;

        if (RestaurantAccess::isStaff($user)) {
            $subscription = RestaurantAccess::subscriptionForRestaurantId($user->restaurant_id);

            if ($subscription === null || $subscription->effectiveStatus() === 'expired') {
                return RestaurantAccess::subscriptionExpiredResponse();
            }
        }

        $restaurant = $user->restaurant_id !== null ? $user->restaurant : null;

        $response = response()->json([
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
                'restaurant_id' => $user->restaurant_id !== null ? (int) $user->restaurant_id : null,
                'restaurant_name' => $restaurant?->name,
            ],
        ]);

        return RestaurantAccess::applyGraceHeaders($response, $subscription);
    }
}
