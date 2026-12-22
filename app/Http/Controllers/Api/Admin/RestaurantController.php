<?php

namespace App\Http\Controllers\Api\Admin;

use App\DTOs\RestaurantUpdateData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Restaurant\UpdateOwnRestaurantRequest;
use App\Http\Resources\RestaurantResource;
use App\Services\Admin\RestaurantService;

class RestaurantController extends Controller
{
    public function __construct(private RestaurantService $restaurantService) {}

    public function show()
    {
        return response()->json([
            'data' => RestaurantResource::make($this->restaurantService->findCurrent()),
        ]);
    }

    public function update(UpdateOwnRestaurantRequest $request)
    {
        $restaurant = $this->restaurantService->update(
            $this->restaurantService->findCurrent(),
            RestaurantUpdateData::fromRequest($request)
        );

        return response()->json([
            'message' => 'Restaurant updated successfully.',
            'data' => RestaurantResource::make($restaurant),
        ]);
    }
}
