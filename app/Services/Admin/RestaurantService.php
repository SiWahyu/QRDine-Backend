<?php

namespace App\Services\Admin;

use App\DTOs\RestaurantUpdateData;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;

class RestaurantService
{
    public function findCurrent(): Restaurant
    {
        return Restaurant::findOrFail(app(CurrentRestaurant::class)->id());
    }

    public function update(Restaurant $restaurant, RestaurantUpdateData $data): Restaurant
    {
        $restaurant->update($data->attributes);

        return $restaurant->fresh();
    }
}
