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

        $restaurant = $user->restaurant_id !== null ? $user->restaurant : null;

        return response()->json([
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
                'restaurant_id' => $user->restaurant_id !== null ? (int) $user->restaurant_id : null,
                'restaurant_name' => $restaurant?->name,
            ],
        ]);
    }
}
