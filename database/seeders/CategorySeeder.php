<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;
use RuntimeException;

class CategorySeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $currentRestaurant = app(CurrentRestaurant::class);

        $categories = [
            ['name' => 'Makanan', 'slug' => 'makanan'],
            ['name' => 'Minuman', 'slug' => 'minuman'],
            ['name' => 'Snack', 'slug' => 'snack'],
        ];

        try {
            foreach (['Warung Sejahtera', 'Kopi Senja'] as $restaurantName) {
                $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

                if ($restaurant === null) {
                    throw new RuntimeException("Restoran '{$restaurantName}' belum ada. Jalankan RestaurantSeeder terlebih dahulu.");
                }

                $currentRestaurant->set($restaurant->id);

                foreach ($categories as $category) {
                    Category::updateOrCreate(
                        [
                            'restaurant_id' => $restaurant->id,
                            'slug' => $category['slug'],
                        ],
                        [
                            'name' => $category['name'],
                            'is_active' => true,
                        ]
                    );
                }
            }
        } finally {
            $currentRestaurant->set(null);
        }
    }
}
