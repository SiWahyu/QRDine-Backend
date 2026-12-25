<?php

namespace Database\Seeders;

use App\Models\Restaurant;
use App\Support\SubscriptionProvisioner;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;

class RestaurantSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $restaurants = [
            [
                'name' => 'Warung Sejahtera',
                'slug' => 'warung-sejahtera',
                'logo' => null,
                'tax_percentage' => 10,
                'service_charge' => 5,
                'phone' => '021-5550101',
                'address' => 'Jl. Merdeka No. 10, Jakarta Pusat',
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
            ],
            [
                'name' => 'Kopi Senja',
                'slug' => 'kopi-senja',
                'logo' => null,
                'tax_percentage' => 11,
                'service_charge' => 0,
                'phone' => '022-5550202',
                'address' => 'Jl. Braga No. 22, Bandung',
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
            ],
        ];

        foreach ($restaurants as $restaurant) {
            $model = Restaurant::updateOrCreate(
                ['name' => $restaurant['name']],
                $restaurant
            );

            SubscriptionProvisioner::pilot($model);
        }
    }
}
