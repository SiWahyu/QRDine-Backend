<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $currentRestaurant = app(CurrentRestaurant::class);
        $currentRestaurant->set(null);

        try {
            $this->call([
                RoleSeeder::class,
                PlanSeeder::class,
                RestaurantSeeder::class,
                CategorySeeder::class,
                MenuSeeder::class,
                TableSeeder::class,
                UserSeeder::class,
                OrderSeeder::class,
            ]);
        } finally {
            $currentRestaurant->set(null);
        }

        $this->printSummary();
    }

    private function printSummary(): void
    {
        if ($this->command === null) {
            return;
        }

        $currentRestaurant = app(CurrentRestaurant::class);
        $restaurantRows = [];

        try {
            foreach ([
                1 => 'Warung Sejahtera',
                2 => 'Kopi Senja',
            ] as $index => $restaurantName) {
                $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

                if ($restaurant === null) {
                    continue;
                }

                $currentRestaurant->set($restaurant->id);

                $tableOne = Table::query()->where('number', '1')->first();
                $nasiGoreng = Menu::query()->where('slug', 'nasi-goreng')->first();

                $restaurantRows[] = [
                    $restaurant->id,
                    $restaurant->name,
                    $tableOne?->token ?? '-',
                    $nasiGoreng?->id ?? '-',
                    User::query()->where('email', "owner-{$index}@contoh.test")->value('email') ?? '-',
                    User::query()->where('email', "kasir-{$index}@contoh.test")->value('email') ?? '-',
                    User::query()->where('email', "dapur-{$index}@contoh.test")->value('email') ?? '-',
                ];
            }
        } finally {
            $currentRestaurant->set(null);
        }

        $this->command->table(
            [
                'Restaurant ID',
                'Nama',
                'Token Meja 1',
                'Menu nasi-goreng ID',
                'Email Owner',
                'Email Kasir',
                'Email Dapur',
            ],
            $restaurantRows
        );

        $globalRows = [
            [
                'Super Admin',
                User::query()->where('email', 'superadmin@contoh.test')->value('email') ?? '-',
                UserSeeder::PASSWORD,
            ],
            [
                'Customer 1',
                User::query()->where('email', 'customer1@contoh.test')->value('email') ?? '-',
                UserSeeder::PASSWORD,
            ],
            [
                'Customer 2',
                User::query()->where('email', 'customer2@contoh.test')->value('email') ?? '-',
                UserSeeder::PASSWORD,
            ],
        ];

        $this->command->table(
            ['Peran', 'Email', 'Password'],
            $globalRows
        );

        $this->command->info('Password semua akun: '.UserSeeder::PASSWORD);
    }
}
