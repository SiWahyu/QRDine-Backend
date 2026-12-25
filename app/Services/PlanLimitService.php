<?php

namespace App\Services;

use App\Exceptions\PlanLimitReachedException;
use App\Models\Restaurant;
use App\Support\RestaurantAccess;
use App\Support\RestaurantUsage;
use Illuminate\Http\Exceptions\HttpResponseException;
use InvalidArgumentException;

class PlanLimitService
{
    private const RESOURCES = [
        'tables' => [
            'plan_column' => 'max_tables',
            'label' => 'meja',
        ],
        'menus' => [
            'plan_column' => 'max_menus',
            'label' => 'menu',
        ],
        'users' => [
            'plan_column' => 'max_users',
            'label' => 'pengguna',
        ],
    ];

    public function ensureCanCreate(?int $restaurantId, string $resource): void
    {
        if (! isset(self::RESOURCES[$resource])) {
            throw new InvalidArgumentException("Unknown plan-limited resource: {$resource}");
        }

        if ($restaurantId === null) {
            throw new HttpResponseException(RestaurantAccess::subscriptionExpiredResponse());
        }

        $restaurant = Restaurant::query()
            ->with('subscription.plan')
            ->find($restaurantId);
        $subscription = $restaurant?->subscription;

        if ($restaurant === null || $subscription === null || $subscription->effectiveStatus() === 'expired') {
            throw new HttpResponseException(RestaurantAccess::subscriptionExpiredResponse());
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            return;
        }

        $config = self::RESOURCES[$resource];
        $limit = $plan->{$config['plan_column']};

        if ($limit === null) {
            return;
        }

        $usage = RestaurantUsage::forRestaurantId($restaurantId);

        if ($usage[$resource] >= (int) $limit) {
            throw new PlanLimitReachedException((int) $limit, $config['label']);
        }
    }
}
