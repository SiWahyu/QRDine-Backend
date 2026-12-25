<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class OrderSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        $currentRestaurant = app(CurrentRestaurant::class);
        $sequence = 0;

        $templates = [
            [
                'status' => 'pending',
                'payment_method' => 'cash',
                'payment_status' => 'pending',
                'payment_expired_minutes' => 15,
                'table' => '1',
                'items' => [
                    ['menu' => 'nasi-goreng', 'quantity' => 1],
                    ['menu' => 'es-teh', 'quantity' => 2],
                ],
            ],
            [
                'status' => 'confirmed',
                'payment_method' => 'online',
                'payment_status' => 'paid',
                'payment_expired_minutes' => null,
                'table' => '2',
                'items' => [
                    ['menu' => 'nasi-goreng', 'quantity' => 2],
                    ['menu' => 'kentang-goreng', 'quantity' => 1],
                ],
            ],
            [
                'status' => 'completed',
                'payment_method' => 'online',
                'payment_status' => 'paid',
                'payment_expired_minutes' => null,
                'table' => '3',
                'items' => [
                    ['menu' => 'es-teh', 'quantity' => 1],
                    ['menu' => 'kentang-goreng', 'quantity' => 2],
                ],
            ],
        ];

        $restaurants = [
            1 => 'Warung Sejahtera',
            2 => 'Kopi Senja',
        ];

        try {
            foreach ($restaurants as $index => $restaurantName) {
                $restaurant = Restaurant::query()->where('name', $restaurantName)->first();

                if ($restaurant === null) {
                    throw new RuntimeException("Restoran '{$restaurantName}' belum ada. Jalankan RestaurantSeeder terlebih dahulu.");
                }

                $currentRestaurant->set($restaurant->id);

                $menus = Menu::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->get()
                    ->keyBy('slug');

                $tables = Table::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->get()
                    ->keyBy('number');

                $customer = User::query()->where('email', "customer{$index}@contoh.test")->first();

                foreach ($templates as $template) {
                    $subtotal = 0;
                    $lines = [];

                    foreach ($template['items'] as $item) {
                        $menu = $menus->get($item['menu']);

                        if ($menu === null) {
                            throw new RuntimeException("Menu '{$item['menu']}' untuk {$restaurantName} belum ada. Jalankan MenuSeeder terlebih dahulu.");
                        }

                        $lineSubtotal = $menu->price * $item['quantity'];
                        $subtotal += $lineSubtotal;

                        $lines[] = [
                            'menu_id' => $menu->id,
                            'menu_name' => $menu->name,
                            'quantity' => $item['quantity'],
                            'price' => $menu->price,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    $taxAmount = round($subtotal * ((float) $restaurant->tax_percentage) / 100, 2);
                    $serviceAmount = round($subtotal * ((float) $restaurant->service_charge) / 100, 2);
                    $total = round($subtotal + $taxAmount + $serviceAmount, 2);

                    $table = $tables->get($template['table']);

                    if ($table === null) {
                        throw new RuntimeException("Meja '{$template['table']}' untuk {$restaurantName} belum ada. Jalankan TableSeeder terlebih dahulu.");
                    }

                    $order = Order::create([
                        'restaurant_id' => $restaurant->id,
                        'user_id' => $customer?->id,
                        'table_id' => $table->id,
                        'customer_name' => "Customer {$index}",
                        'customer_email' => $customer?->email ?? "customer{$index}@contoh.test",
                        'customer_phone' => '08120000000'.$index,
                        'order_number' => $this->generateOrderNumber($sequence++),
                        'payment_method' => $template['payment_method'],
                        'payment_status' => $template['payment_status'],
                        'payment_expired_at' => $template['payment_expired_minutes'] !== null
                            ? now()->addMinutes($template['payment_expired_minutes'])
                            : null,
                        'status' => $template['status'],
                        'subtotal' => $subtotal,
                        'tax_amount' => $taxAmount,
                        'service_amount' => $serviceAmount,
                        'total' => $total,
                    ]);

                    foreach ($lines as $line) {
                        OrderItem::create([
                            'order_id' => $order->id,
                            'menu_id' => $line['menu_id'],
                            'menu_name' => $line['menu_name'],
                            'quantity' => $line['quantity'],
                            'price' => $line['price'],
                            'subtotal' => $line['subtotal'],
                        ]);
                    }
                }
            }
        } finally {
            $currentRestaurant->set(null);
        }
    }

    private function generateOrderNumber(int $offsetSeconds): string
    {
        return 'ORD-'.
            now()->subSeconds($offsetSeconds)->format('YmdHis').
            '-'.
            strtoupper(Str::random(10));
    }
}
