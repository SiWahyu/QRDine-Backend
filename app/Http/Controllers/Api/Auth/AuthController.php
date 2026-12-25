<?php

namespace App\Http\Controllers\Api\Auth;

use App\DTOs\CustomerData;
use App\DTOs\RestaurantProvisionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CustomerRegisterRequest;
use App\Http\Requests\Auth\LoginUserRequest;
use App\Http\Requests\Restaurant\StoreRestaurantRequest;
use App\Http\Resources\Admin\TableResource;
use App\Http\Resources\Admin\UserResource;
use App\Http\Resources\RestaurantResource;
use App\Services\Auth\AuthService;
use App\Services\TenantOnboardingService;
use App\Support\RestaurantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{

    public function __construct(
        private AuthService $authService,
        private TenantOnboardingService $onboardingService,
    ) {}

    public function login(LoginUserRequest $request)
    {

        if (!Auth::attempt($request->validated())) {
            return response()->json([
                'message' => 'Invalid email or password.'
            ], 401);
        }

        $user = Auth::user();

        if (RestaurantAccess::isInactiveForStaff($user)) {
            Auth::logout();

            return RestaurantAccess::inactiveResponse();
        }

        $subscription = null;

        if (RestaurantAccess::isStaff($user)) {
            $subscription = RestaurantAccess::subscriptionForRestaurantId($user->restaurant_id);

            if ($subscription === null || $subscription->effectiveStatus() === 'expired') {
                Auth::logout();

                return RestaurantAccess::subscriptionExpiredResponse();
            }
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        $response = response()->json([
            'message' => 'Login successful',
            'data' => [
                'user' => UserResource::make($user),
                'token' => $token
            ]
        ]);

        return RestaurantAccess::applyGraceHeaders($response, $subscription);
    }

    public function logout(Request $request)
    {

        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Logout successful',
        ]);
    }

    public function register(CustomerRegisterRequest $request)
    {

        $data = CustomerData::fromRequest($request);

        $result = $this->authService->register($data);

        return response()->json([
            'message' => 'User created successfully',
            'data' => [
                'user' => UserResource::make($result['user']),
                'token' => $result['token']
            ]
        ]);
    }

    public function registerRestaurant(StoreRestaurantRequest $request)
    {
        $result = $this->onboardingService->create(
            RestaurantProvisionData::fromRequest($request)
        );

        return response()->json([
            'message' => 'Restaurant registered successfully.',
            'data' => [
                'restaurant' => RestaurantResource::make($result['restaurant']),
                'owner' => UserResource::make($result['owner']->load('roles')),
                'table' => TableResource::make($result['table']),
            ],
        ], 201);
    }
}