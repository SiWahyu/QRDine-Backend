<?php

namespace App\Services\Admin;

use App\DTOs\UserData;
use App\Models\User;
use App\Services\PlanLimitService;
use App\Support\CurrentRestaurant;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    public const ALLOWED_ROLES = ['admin', 'kitchen', 'cashier'];

    public function __construct(private readonly PlanLimitService $planLimitService) {}

    public function getAll()
    {

        return User::query()
            ->where('restaurant_id', app(CurrentRestaurant::class)->id())
            ->with('roles')
            ->latest()
            ->get([
                'id',
                'name',
                'email',
                'created_at'
            ]);
    }

    public function store(UserData $data)
    {
        $this->ensureAllowedRole($data->role);
        $this->planLimitService->ensureCanCreate(app(CurrentRestaurant::class)->id(), 'users');

        $user = User::create([
            'restaurant_id' => app(CurrentRestaurant::class)->id(),
            'name' => $data->name,
            'email' => $data->email,
            'password' => Hash::make($data->password)
        ]);

        $user->assignRole($data->role);

        return $user;
    }

    public function update(User $user, UserData $data)
    {
        $this->ensureAllowedRole($data->role);

        $user->name = $data->name;
        $user->email = $data->email;

        if ($data->password !== null && $data->password !== '') {
            $user->password = Hash::make($data->password);
        }

        $user->syncRoles($data->role);
        return $user->save();
    }

    public function delete(User $user)
    {
        return $user->delete();
    }

    private function ensureAllowedRole(string $role): void
    {
        if (! in_array($role, self::ALLOWED_ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => ['The selected role is invalid.'],
            ]);
        }
    }
}
