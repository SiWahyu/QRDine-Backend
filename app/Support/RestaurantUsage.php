<?php

namespace App\Support;

use App\Models\Menu;
use App\Models\Scopes\RestaurantScope;
use App\Models\Table;
use App\Models\User;

class RestaurantUsage
{
    /**
     * @return array{tables: int, menus: int, users: int}
     */
    public static function forRestaurantId(int $restaurantId): array
    {
        return [
            'tables' => Table::query()
                ->withoutGlobalScope(RestaurantScope::class)
                ->where('restaurant_id', $restaurantId)
                ->count(),
            'menus' => Menu::query()
                ->withoutGlobalScope(RestaurantScope::class)
                ->where('restaurant_id', $restaurantId)
                ->count(),
            'users' => User::query()
                ->where('restaurant_id', $restaurantId)
                ->count(),
        ];
    }
}
