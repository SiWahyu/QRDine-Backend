<?php

namespace App\Services;

use App\DTOs\RestaurantProvisionData;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\SubscriptionProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class TenantOnboardingService
{
    public function create(RestaurantProvisionData $data): array
    {
        return DB::transaction(function () use ($data) {
            $role = Role::query()
                ->where('name', 'admin')
                ->where('guard_name', 'web')
                ->first();

            if ($role === null) {
                throw new RuntimeException("Role 'admin' belum tersedia.");
            }

            $restaurant = Restaurant::create([
                'name' => $data->name,
                'slug' => Restaurant::generateUniqueSlug($data->name),
                'tax_percentage' => $data->taxPercentage,
                'service_charge' => $data->serviceCharge,
                'phone' => $data->phone,
                'address' => $data->address,
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
            ]);

            $owner = User::create([
                'restaurant_id' => $restaurant->id,
                'name' => $data->ownerName,
                'email' => $data->ownerEmail,
                'password' => Hash::make($data->ownerPassword),
            ]);

            $owner->assignRole($role);

            $restaurant->update(['owner_id' => $owner->id]);

            $table = Table::create([
                'restaurant_id' => $restaurant->id,
                'number' => '1',
                'token' => Table::generateUniqueToken(),
            ]);

            SubscriptionProvisioner::trial($restaurant);

            return [
                'restaurant' => $restaurant->fresh(),
                'owner' => $owner,
                'table' => $table,
            ];
        });
    }
}
