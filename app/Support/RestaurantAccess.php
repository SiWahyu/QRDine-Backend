<?php

namespace App\Support;

use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RestaurantAccess
{
    public const INACTIVE_CODE = 'restaurant_inactive';

    public const SUBSCRIPTION_EXPIRED_CODE = 'subscription_expired';

    private const STAFF_ROLES = ['admin', 'kitchen', 'cashier'];

    public static function inactiveResponse(string $message = 'Restoran tidak aktif'): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => self::INACTIVE_CODE,
        ], 403);
    }

    public static function subscriptionExpiredResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Langganan restoran telah berakhir',
            'code' => self::SUBSCRIPTION_EXPIRED_CODE,
        ], 403);
    }

    public static function isStaff(?User $user): bool
    {
        return $user !== null
            && $user->restaurant_id !== null
            && $user->hasAnyRole(self::STAFF_ROLES);
    }

    public static function isInactiveForStaff(?User $user): bool
    {
        if (! self::isStaff($user)) {
            return false;
        }

        $restaurant = Restaurant::find($user->restaurant_id);

        return ! $restaurant || ! $restaurant->is_active;
    }

    public static function subscriptionForRestaurantId(?int $restaurantId): ?Subscription
    {
        if ($restaurantId === null) {
            return null;
        }

        return Subscription::query()
            ->with('plan')
            ->where('restaurant_id', $restaurantId)
            ->first();
    }

    public static function applyGraceHeaders(Response $response, ?Subscription $subscription): Response
    {
        if ($subscription === null || $subscription->effectiveStatus() !== 'grace') {
            return $response;
        }

        $response->headers->set('X-Subscription-Status', 'grace');

        $periodEnd = $subscription->periodEnd();

        if ($periodEnd !== null) {
            $response->headers->set('X-Subscription-Ends-At', $periodEnd->toISOString());
        }

        return $response;
    }
}
