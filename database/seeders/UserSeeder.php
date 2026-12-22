<?php

namespace Database\Seeders;

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public const PASSWORD = 'password';

    private const GUARD = 'web';

    public function run(): void
    {
        $this->ensureNotProduction();

        $restaurants = [
            1 => 'Warung Sejahtera',
            2 => 'Kopi Senja',
        ];

        foreach ($restaurants as $index => $restaurantName) {
            $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

            if ($restaurant === null) {
                throw new RuntimeException("Restoran '{$restaurantName}' belum ada. Jalankan RestaurantSeeder terlebih dahulu.");
            }

            $owner = $this->seedUser("Owner {$restaurantName}", "owner-{$index}@contoh.test", $restaurant->id, 'admin');
            $this->seedUser("Kasir {$restaurantName}", "kasir-{$index}@contoh.test", $restaurant->id, 'cashier');
            $this->seedUser("Staf Dapur {$restaurantName}", "dapur-{$index}@contoh.test", $restaurant->id, 'kitchen');

            $restaurant->update(['owner_id' => $owner->id]);
        }

        $this->seedUser('Super Admin', 'superadmin@contoh.test', null, 'super_admin');
        $this->seedUser('Customer 1', 'customer1@contoh.test', null, 'customer');
        $this->seedUser('Customer 2', 'customer2@contoh.test', null, 'customer');
    }

    private function seedUser(string $name, string $email, ?int $restaurantId, string $roleName): User
    {
        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'restaurant_id' => $restaurantId,
            ]
        );

        $role = Role::query()
            ->where('name', $roleName)
            ->where('guard_name', self::GUARD)
            ->first();

        if ($role === null) {
            $this->command?->warn("Role '{$roleName}' (guard ".self::GUARD.") belum ada; user {$email} dibuat tanpa role.");

            return $user;
        }

        $user->syncRoles([$role]);

        return $user;
    }
}
