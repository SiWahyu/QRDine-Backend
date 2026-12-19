<?php

namespace App\Http\Controllers\Api\Auth;

use App\DTOs\CustomerData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CustomerRegisterRequest;
use App\Http\Requests\Auth\LoginUserRequest;
use App\Http\Resources\Admin\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{

    public function __construct(private AuthService $authService) {}

    public function login(LoginUserRequest $request)
    {

        if (!Auth::attempt($request->validated())) {
            return response()->json([
                'message' => 'Invalid email or password.'
            ], 401);
        }

        $user = Auth::user();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'data' => [
                'user' => UserResource::make($user),
                'token' => $token
            ]
        ]);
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
}