<?php

namespace App\Http\Controllers\Api\Admin;

use App\DTOs\RestaurantUpdateData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Restaurant\UpdateOwnRestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\Services\Admin\RestaurantService;
use App\Support\CurrentRestaurant;

class RestaurantController extends Controller
{
    public function __construct(private RestaurantService $restaurantService) {}

    public function update(UpdateOwnRestaurantRequest $request)
    {
        $restaurant = Restaurant::findOrFail(app(CurrentRestaurant::class)->id());

        $restaurant = $this->restaurantService->update(
            $restaurant,
            RestaurantUpdateData::fromRequest($request)
        );

        return response()->json([
            'message' => 'Restaurant updated successfully.',
            'data' => RestaurantResource::make($restaurant),
        ]);
    }
}
