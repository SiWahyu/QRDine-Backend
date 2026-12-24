<?php

namespace App\Support;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class RestaurantAccess
{
    public const INACTIVE_CODE = 'restaurant_inactive';

    private const STAFF_ROLES = ['admin', 'kitchen', 'cashier'];

    public static function inactiveResponse(string $message = 'Restoran tidak aktif'): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => self::INACTIVE_CODE,
        ], 403);
    }

    public static function isInactiveForStaff(?User $user): bool
    {
        if (! $user || $user->restaurant_id === null) {
            return false;
        }

        if (! $user->hasAnyRole(self::STAFF_ROLES)) {
            return false;
        }

        $restaurant = Restaurant::find($user->restaurant_id);

        return ! $restaurant || ! $restaurant->is_active;
    }
}
