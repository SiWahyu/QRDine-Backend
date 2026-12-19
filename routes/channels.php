<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('restaurant.{restaurantId}.orders', function (User $user, int $restaurantId) {
    return $user->restaurant_id !== null
        && (int) $user->restaurant_id === $restaurantId;
});
