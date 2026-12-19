<?php

namespace Database\Seeders;

use App\Models\Restaurant;
use App\Models\Table;
use App\Support\CurrentRestaurant;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class TableSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $currentRestaurant = app(CurrentRestaurant::class);
        $usedTokens = [];

        try {
            foreach (['Warung Sejahtera', 'Kopi Senja'] as $restaurantName) {
                $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

                if ($restaurant === null) {
                    throw new RuntimeException("Restoran '{$restaurantName}' belum ada. Jalankan RestaurantSeeder terlebih dahulu.");
                }

                $currentRestaurant->set($restaurant->id);

                foreach (range(1, 5) as $number) {
                    $table = Table::withTrashed()->firstOrNew([
                        'restaurant_id' => $restaurant->id,
                        'number' => (string) $number,
                    ]);

                    if ($table->exists) {
                        $usedTokens[] = $table->token;
                    } else {
                        do {
                            $token = Str::random(32);
                        } while (in_array($token, $usedTokens, true));

                        $table->token = $token;
                        $usedTokens[] = $token;
                    }

                    $table->save();

                    if ($table->trashed()) {
                        $table->restore();
                    }
                }
            }
        } finally {
            $currentRestaurant->set(null);
        }
    }
}
