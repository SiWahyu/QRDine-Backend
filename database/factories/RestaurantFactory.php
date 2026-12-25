<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Support\SubscriptionProvisioner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    protected $model = Restaurant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'logo' => null,
            'tax_percentage' => 10,
            'service_charge' => 5,
            'phone' => fake()->numerify('021-#######'),
            'address' => fake()->address(),
            'is_active' => true,
            'owner_id' => null,
            'timezone' => 'Asia/Jakarta',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Restaurant $restaurant) {
            SubscriptionProvisioner::pilot($restaurant);
        });
    }
}
