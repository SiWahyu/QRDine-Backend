<?php

namespace Database\Seeders;

use App\Models\Restaurant;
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
                'logo' => null,
                'tax_percentage' => 10,
                'service_charge' => 5,
                'phone' => '021-5550101',
                'address' => 'Jl. Merdeka No. 10, Jakarta Pusat',
            ],
            [
                'name' => 'Kopi Senja',
                'logo' => null,
                'tax_percentage' => 11,
                'service_charge' => 0,
                'phone' => '022-5550202',
                'address' => 'Jl. Braga No. 22, Bandung',
            ],
        ];

        foreach ($restaurants as $restaurant) {
            Restaurant::updateOrCreate(
                ['name' => $restaurant['name']],
                $restaurant
            );
        }
    }
}
