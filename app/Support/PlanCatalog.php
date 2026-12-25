<?php

namespace App\Support;

use App\Models\Plan;

class PlanCatalog
{
    public static function all(): array
    {
        return [
            'starter' => [
                'name' => 'Starter',
                'price_monthly' => 99000,
                'max_tables' => 5,
                'max_menus' => 30,
                'max_users' => 3,
                'is_public' => true,
                'is_active' => true,
            ],
            'pro' => [
                'name' => 'Pro',
                'price_monthly' => 249000,
                'max_tables' => 30,
                'max_menus' => 150,
                'max_users' => 10,
                'is_public' => true,
                'is_active' => true,
            ],
            'pilot' => [
                'name' => 'Pilot',
                'price_monthly' => 0,
                'max_tables' => null,
                'max_menus' => null,
                'max_users' => null,
                'is_public' => false,
                'is_active' => true,
            ],
        ];
    }

    public static function get(string $slug): array
    {
        return self::all()[$slug];
    }

    public static function firstOrCreate(string $slug): Plan
    {
        return Plan::query()->firstOrCreate(
            ['slug' => $slug],
            self::get($slug)
        );
    }
}
