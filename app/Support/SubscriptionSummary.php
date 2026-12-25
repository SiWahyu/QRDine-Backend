<?php

namespace App\Support;

use App\Models\Plan;
use App\Models\Subscription;

class SubscriptionSummary
{
    /**
     * @param  array{tables: int, menus: int, users: int}  $usage
     * @return array<string, mixed>
     */
    public static function for(?Subscription $subscription, array $usage): array
    {
        if ($subscription === null) {
            return [
                'plan' => null,
                'status' => 'expired',
                'period_end' => null,
                'days_remaining' => 0,
                'usage' => $usage,
                'limits' => [
                    'max_tables' => null,
                    'max_menus' => null,
                    'max_users' => null,
                ],
            ];
        }

        $subscription->loadMissing('plan');
        $plan = $subscription->plan;

        return [
            'plan' => self::plan($plan),
            'status' => $subscription->effectiveStatus(),
            'period_end' => $subscription->periodEnd()?->toISOString(),
            'days_remaining' => $subscription->daysRemaining(),
            'usage' => $usage,
            'limits' => [
                'max_tables' => $plan?->max_tables,
                'max_menus' => $plan?->max_menus,
                'max_users' => $plan?->max_users,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function plan(?Plan $plan): ?array
    {
        if ($plan === null) {
            return null;
        }

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'slug' => $plan->slug,
            'price_monthly' => $plan->price_monthly,
            'max_tables' => $plan->max_tables,
            'max_menus' => $plan->max_menus,
            'max_users' => $plan->max_users,
            'is_public' => $plan->is_public,
            'is_active' => $plan->is_active,
        ];
    }
}
