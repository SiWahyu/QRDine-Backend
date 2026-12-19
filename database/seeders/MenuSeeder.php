<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;
use RuntimeException;

class MenuSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $currentRestaurant = app(CurrentRestaurant::class);
        $menusByRestaurant = $this->menuDefinitions();

        try {
            foreach ($menusByRestaurant as $restaurantName => $menus) {
                $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

                if ($restaurant === null) {
                    throw new RuntimeException("Restoran '{$restaurantName}' belum ada. Jalankan RestaurantSeeder terlebih dahulu.");
                }

                $currentRestaurant->set($restaurant->id);

                $categories = Category::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->get()
                    ->keyBy('slug');

                foreach ($menus as $menu) {
                    $category = $categories->get($menu['category']);

                    if ($category === null) {
                        throw new RuntimeException("Kategori '{$menu['category']}' untuk {$restaurantName} belum ada. Jalankan CategorySeeder terlebih dahulu.");
                    }

                    Menu::updateOrCreate(
                        [
                            'restaurant_id' => $restaurant->id,
                            'slug' => $menu['slug'],
                        ],
                        [
                            'category_id' => $category->id,
                            'name' => $menu['name'],
                            'description' => $menu['description'],
                            'price' => $menu['price'],
                            'image' => $menu['image'],
                            'is_available' => $menu['is_available'],
                        ]
                    );
                }
            }
        } finally {
            $currentRestaurant->set(null);
        }
    }

    private function menuDefinitions(): array
    {
        return [
            'Warung Sejahtera' => [
                [
                    'category' => 'makanan',
                    'name' => 'Nasi Goreng Kampung',
                    'slug' => 'nasi-goreng',
                    'description' => 'Nasi goreng khas Warung Sejahtera dengan bumbu kampung.',
                    'price' => 22000,
                    'image' => 'menus/warung-sejahtera/nasi-goreng.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'makanan',
                    'name' => 'Ayam Bakar Madu',
                    'slug' => 'ayam-bakar-madu',
                    'description' => 'Ayam bakar dengan glasir madu.',
                    'price' => 30000,
                    'image' => 'menus/warung-sejahtera/ayam-bakar-madu.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'makanan',
                    'name' => 'Soto Ayam Sejahtera',
                    'slug' => 'soto-ayam-sejahtera',
                    'description' => 'Soto ayam dengan kuah kuning hangat.',
                    'price' => 18000,
                    'image' => 'menus/warung-sejahtera/soto-ayam-sejahtera.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Es Teh Manis',
                    'slug' => 'es-teh',
                    'description' => 'Es teh manis segar.',
                    'price' => 6000,
                    'image' => 'menus/warung-sejahtera/es-teh.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Es Jeruk Peras',
                    'slug' => 'es-jeruk-peras',
                    'description' => 'Es jeruk peras segar.',
                    'price' => 10000,
                    'image' => 'menus/warung-sejahtera/es-jeruk-peras.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Kopi Hitam Sejahtera',
                    'slug' => 'kopi-hitam-sejahtera',
                    'description' => 'Kopi hitam tubruk.',
                    'price' => 12000,
                    'image' => 'menus/warung-sejahtera/kopi-hitam-sejahtera.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Kentang Goreng',
                    'slug' => 'kentang-goreng',
                    'description' => 'Kentang goreng renyah.',
                    'price' => 15000,
                    'image' => 'menus/warung-sejahtera/kentang-goreng.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Tahu Crispy Sejahtera',
                    'slug' => 'tahu-crispy-sejahtera',
                    'description' => 'Tahu goreng crispy.',
                    'price' => 12000,
                    'image' => 'menus/warung-sejahtera/tahu-crispy-sejahtera.jpg',
                    'is_available' => false,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Tempe Mendoan',
                    'slug' => 'tempe-mendoan',
                    'description' => 'Tempe mendoan hangat.',
                    'price' => 10000,
                    'image' => 'menus/warung-sejahtera/tempe-mendoan.jpg',
                    'is_available' => true,
                ],
            ],
            'Kopi Senja' => [
                [
                    'category' => 'makanan',
                    'name' => 'Nasi Goreng Senja',
                    'slug' => 'nasi-goreng',
                    'description' => 'Nasi goreng khas Kopi Senja dengan bumbu rempah.',
                    'price' => 25000,
                    'image' => 'menus/kopi-senja/nasi-goreng.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'makanan',
                    'name' => 'Ayam Penyet Senja',
                    'slug' => 'ayam-penyet-senja',
                    'description' => 'Ayam penyet dengan sambal khas Senja.',
                    'price' => 28000,
                    'image' => 'menus/kopi-senja/ayam-penyet-senja.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'makanan',
                    'name' => 'Mie Goreng Senja',
                    'slug' => 'mie-goreng-senja',
                    'description' => 'Mie goreng dengan sayuran segar.',
                    'price' => 20000,
                    'image' => 'menus/kopi-senja/mie-goreng-senja.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Es Teh Lemon',
                    'slug' => 'es-teh',
                    'description' => 'Es teh dengan perasan lemon.',
                    'price' => 8000,
                    'image' => 'menus/kopi-senja/es-teh.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Kopi Susu Senja',
                    'slug' => 'kopi-susu-senja',
                    'description' => 'Kopi susu gula aren.',
                    'price' => 22000,
                    'image' => 'menus/kopi-senja/kopi-susu-senja.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'minuman',
                    'name' => 'Matcha Latte Senja',
                    'slug' => 'matcha-latte-senja',
                    'description' => 'Matcha latte lembut.',
                    'price' => 25000,
                    'image' => 'menus/kopi-senja/matcha-latte-senja.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Kentang Goreng Pedas',
                    'slug' => 'kentang-goreng',
                    'description' => 'Kentang goreng dengan bumbu pedas.',
                    'price' => 18000,
                    'image' => 'menus/kopi-senja/kentang-goreng.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Pisang Goreng Senja',
                    'slug' => 'pisang-goreng-senja',
                    'description' => 'Pisang goreng renyah.',
                    'price' => 14000,
                    'image' => 'menus/kopi-senja/pisang-goreng-senja.jpg',
                    'is_available' => true,
                ],
                [
                    'category' => 'snack',
                    'name' => 'Dimsum Ayam Senja',
                    'slug' => 'dimsum-ayam-senja',
                    'description' => 'Dimsum ayam kukus.',
                    'price' => 17000,
                    'image' => 'menus/kopi-senja/dimsum-ayam-senja.jpg',
                    'is_available' => false,
                ],
            ],
        ];
    }
}
