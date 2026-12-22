<?php

namespace App\Services\Admin;

use App\DTOs\RestaurantUpdateData;
use App\Models\Restaurant;

class RestaurantService
{
    public function update(Restaurant $restaurant, RestaurantUpdateData $data): Restaurant
    {
        $restaurant->update($data->attributes);

        return $restaurant->fresh();
    }
}
