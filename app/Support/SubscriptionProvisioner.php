<?php

namespace App\Support;

use App\Models\Restaurant;
use App\Models\Subscription;

class SubscriptionProvisioner
{
    public static function pilot(Restaurant $restaurant): Subscription
    {
        $plan = PlanCatalog::firstOrCreate('pilot');

        return Subscription::query()->firstOrCreate(
            ['restaurant_id' => $restaurant->id],
            [
                'plan_id' => $plan->id,
                'status' => 'active',
                'trial_ends_at' => null,
                'current_period_end' => null,
                'notes' => null,
            ]
        );
    }

    public static function trial(Restaurant $restaurant, string $planSlug = 'starter'): Subscription
    {
        $plan = PlanCatalog::firstOrCreate($planSlug);

        return Subscription::query()->create([
            'restaurant_id' => $restaurant->id,
            'plan_id' => $plan->id,
            'status' => 'trial',
            'trial_ends_at' => now()->addDays((int) config('tenancy.trial_days', 14)),
            'current_period_end' => null,
            'notes' => null,
        ]);
    }
}
