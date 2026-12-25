<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class SubscriptionBackfill
{
    public static function run(): void
    {
        $pilot = PlanCatalog::firstOrCreate('pilot');
        $now = now();

        foreach (DB::table('restaurants')->pluck('id') as $restaurantId) {
            DB::table('subscriptions')->insertOrIgnore([
                'restaurant_id' => $restaurantId,
                'plan_id' => $pilot->id,
                'status' => 'active',
                'trial_ends_at' => null,
                'current_period_end' => null,
                'notes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
