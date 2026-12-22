<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\DTOs\RestaurantProvisionData;
use App\DTOs\RestaurantUpdateData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Restaurant\StoreRestaurantRequest;
use App\Http\Requests\SuperAdmin\ListRestaurantsRequest;
use App\Http\Requests\SuperAdmin\UpdateRestaurantActiveRequest;
use App\Http\Requests\SuperAdmin\UpdateRestaurantRequest;
use App\Http\Resources\SuperAdmin\RestaurantResource;
use App\Models\Restaurant;
use App\Services\SuperAdmin\RestaurantService;
use App\Services\TenantOnboardingService;

class RestaurantController extends Controller
{
    public function __construct(
        private RestaurantService $restaurantService,
        private TenantOnboardingService $onboardingService,
    ) {}

    public function index(ListRestaurantsRequest $request)
    {
        $restaurants = $this->restaurantService->paginate($request->validated());

        return RestaurantResource::collection($restaurants);
    }

    public function store(StoreRestaurantRequest $request)
    {
        $result = $this->onboardingService->create(
            RestaurantProvisionData::fromRequest($request)
        );

        return response()->json([
            'message' => 'Restaurant created successfully.',
            'data' => RestaurantResource::make(
                $this->restaurantService->show($result['restaurant']->id)
            ),
        ], 201);
    }

    public function show(Restaurant $restaurant)
    {
        return response()->json([
            'data' => RestaurantResource::make(
                $this->restaurantService->show($restaurant->id)
            ),
        ]);
    }

    public function update(UpdateRestaurantRequest $request, Restaurant $restaurant)
    {
        $restaurant = $this->restaurantService->update(
            $restaurant,
            RestaurantUpdateData::fromRequest($request)
        );

        return response()->json([
            'message' => 'Restaurant updated successfully.',
            'data' => RestaurantResource::make($restaurant),
        ]);
    }

    public function updateActive(UpdateRestaurantActiveRequest $request, Restaurant $restaurant)
    {
        $restaurant = $this->restaurantService->setActive(
            $restaurant,
            $request->boolean('is_active')
        );

        return response()->json([
            'message' => 'Restaurant status updated successfully.',
            'data' => RestaurantResource::make($restaurant),
        ]);
    }
}
