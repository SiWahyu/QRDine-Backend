<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CurrentRestaurant::class)->set(null);

        foreach (['admin', 'kitchen', 'cashier', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function createRestaurant(string $name, string $timezone = 'Asia/Jakarta'): Restaurant
    {
        return Restaurant::factory()->create([
            'name' => $name,
            'slug' => Restaurant::generateUniqueSlug($name),
            'tax_percentage' => 10,
            'service_charge' => 5,
            'is_active' => true,
            'timezone' => $timezone,
        ]);
    }

    private function createCategory(Restaurant $restaurant, string $name = 'Makanan'): Category
    {
        return Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function createMenu(
        Restaurant $restaurant,
        Category $category,
        string $name = 'Nasi Goreng',
        int $price = 20000
    ): Menu {
        return Menu::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => 'Enak',
            'price' => $price,
            'image' => 'menus/test.jpg',
            'is_available' => true,
        ]);
    }

    private function createTable(Restaurant $restaurant): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => 'T-'.Str::upper(Str::random(8)),
            'token' => Str::random(32),
        ]);
    }

    private function createStaff(Restaurant $restaurant, string $role): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    private function createOrder(
        Restaurant $restaurant,
        string $createdAtUtc,
        float $total = 23000,
        string $paymentMethod = 'cash',
        string $paymentStatus = 'paid',
        string $status = 'confirmed',
        array $items = []
    ): Order {
        $order = Order::create([
            'restaurant_id' => $restaurant->id,
            'table_id' => $this->createTable($restaurant)->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'order_number' => 'ORD-'.Str::upper(Str::random(12)),
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'status' => $status,
            'subtotal' => $total,
            'tax_amount' => 0,
            'service_amount' => 0,
            'total' => $total,
        ]);

        DB::table('orders')->where('id', $order->id)->update([
            'created_at' => $createdAtUtc,
            'updated_at' => $createdAtUtc,
        ]);

        foreach ($items as $item) {
            /** @var Menu $menu */
            $menu = $item['menu'];
            $quantity = $item['quantity'] ?? 1;
            $price = $item['price'] ?? $menu->price;
            $subtotal = $item['subtotal'] ?? $price * $quantity;

            OrderItem::create([
                'order_id' => $order->id,
                'menu_id' => $menu->id,
                'menu_name' => array_key_exists('menu_name', $item) ? $item['menu_name'] : $menu->name,
                'quantity' => $quantity,
                'price' => $price,
                'subtotal' => $subtotal,
            ]);
        }

        return $order;
    }

    public function test_only_restaurant_admin_can_access_sales_report(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $url = '/api/admin/reports/sales?from=2026-01-01&to=2026-01-01';

        $this->getJson($url)->assertUnauthorized();

        foreach (['kitchen', 'cashier'] as $role) {
            Sanctum::actingAs($this->createStaff($restaurant, $role));
            $this->getJson($url)->assertForbidden();
        }

        $customer = User::factory()->create(['restaurant_id' => null]);
        $customer->assignRole('customer');
        Sanctum::actingAs($customer);
        $this->getJson($url)->assertForbidden();

        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));
        $this->getJson($url)->assertOk();
    }

    public function test_sales_report_validates_date_range(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));

        $this->getJson('/api/admin/reports/sales')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from', 'to']);

        $this->getJson('/api/admin/reports/sales?from=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/admin/reports/sales?from=2026-01-01&to=2026-13-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/admin/reports/sales?from=2026-02-30&to=2026-03-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('from');

        $this->getJson('/api/admin/reports/sales?from=2026-01-02&to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/admin/reports/sales?from=2024-01-01&to=2025-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/admin/reports/sales?from=2024-01-01&to=2024-12-31')
            ->assertOk();
    }

    public function test_sales_report_aggregates_only_paid_orders_in_range_and_includes_zero_days(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $this->createOrder($restaurantA, '2025-12-31 17:30:00', 22000, 'cash');
        $this->createOrder($restaurantA, '2026-01-01 16:30:00', 33000, 'online', 'paid', 'completed');
        $this->createOrder($restaurantA, '2026-01-01 17:00:00', 44000, 'cash');
        $this->createOrder($restaurantA, '2026-01-03 17:00:00', 55000, 'cash');
        $this->createOrder($restaurantA, '2026-01-01 03:00:00', 99000, 'cash', 'pending', 'pending');
        $this->createOrder($restaurantA, '2026-01-01 04:00:00', 88000, 'online', 'failed');
        $this->createOrder($restaurantA, '2026-01-01 05:00:00', 77000, 'cash', 'pending', 'cancelled');
        $this->createOrder($restaurantB, '2026-01-01 05:00:00', 123000, 'cash');

        Sanctum::actingAs($this->createStaff($restaurantA, 'admin'));

        $response = $this->getJson('/api/admin/reports/sales?from=2026-01-01&to=2026-01-03')
            ->assertOk();

        $response->assertJsonPath('data.summary.orders_count', 3)
            ->assertJsonPath('data.summary.total_sales', 99000)
            ->assertJsonPath('data.summary.average_order_value', 33000);

        $this->assertEquals([
            ['date' => '2026-01-01', 'orders_count' => 2, 'total' => 55000],
            ['date' => '2026-01-02', 'orders_count' => 1, 'total' => 44000],
            ['date' => '2026-01-03', 'orders_count' => 0, 'total' => 0],
        ], $response->json('data.by_day'));

        $paymentMethods = collect($response->json('data.by_payment_method'))->keyBy('payment_method');

        $this->assertEquals([
            'payment_method' => 'cash',
            'orders_count' => 2,
            'total' => 66000,
        ], $paymentMethods['cash']);
        $this->assertEquals([
            'payment_method' => 'online',
            'orders_count' => 1,
            'total' => 33000,
        ], $paymentMethods['online']);
        $this->assertSame([], $response->json('data.top_menus'));
    }

    public function test_sales_report_uses_restaurant_timezone_including_dst_offset(): void
    {
        $restaurant = $this->createRestaurant('Restoran New York', 'America/New_York');

        $this->createOrder($restaurant, '2026-07-02 03:30:00', 10000);
        $this->createOrder($restaurant, '2026-07-02 04:30:00', 20000);

        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));

        $this->getJson('/api/admin/reports/sales?from=2026-07-01&to=2026-07-01')
            ->assertOk()
            ->assertJsonPath('data.summary.orders_count', 1)
            ->assertJsonPath('data.summary.total_sales', 10000)
            ->assertJsonPath('data.by_day.0.date', '2026-07-01')
            ->assertJsonPath('data.by_day.0.orders_count', 1);

        $this->getJson('/api/admin/reports/sales?from=2026-07-02&to=2026-07-02')
            ->assertOk()
            ->assertJsonPath('data.summary.orders_count', 1)
            ->assertJsonPath('data.summary.total_sales', 20000)
            ->assertJsonPath('data.by_day.0.date', '2026-07-02')
            ->assertJsonPath('data.by_day.0.orders_count', 1);
    }

    public function test_top_menus_uses_name_snapshot_and_falls_back_to_menu_name(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menuA = $this->createMenu($restaurant, $category, 'Nasi Goreng', 20000);
        $menuB = $this->createMenu($restaurant, $category, 'Es Teh', 5000);

        $this->createOrder($restaurant, '2026-01-10 03:00:00', 65000, 'cash', 'paid', 'confirmed', [
            [
                'menu' => $menuA,
                'quantity' => 2,
                'price' => 20000,
                'subtotal' => 40000,
                'menu_name' => 'Nasi Goreng Lama',
            ],
            [
                'menu' => $menuB,
                'quantity' => 3,
                'price' => 5000,
                'subtotal' => 15000,
                'menu_name' => null,
            ],
        ]);

        $this->createOrder($restaurant, '2026-01-10 03:00:00', 999999, 'cash', 'pending', 'pending', [
            [
                'menu' => $menuA,
                'quantity' => 100,
                'price' => 9999,
                'subtotal' => 999900,
                'menu_name' => 'Pending Menu',
            ],
        ]);

        $menuA->update(['name' => 'Nasi Goreng Baru', 'price' => 99999]);
        $menuB->update(['name' => 'Es Teh Baru', 'price' => 9999]);
        $menuB->delete();

        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));

        $response = $this->getJson('/api/admin/reports/sales?from=2026-01-10&to=2026-01-10')
            ->assertOk();

        $this->assertEquals([
            [
                'menu_id' => $menuB->id,
                'name' => 'Es Teh Baru',
                'quantity' => 3,
                'revenue' => 15000,
            ],
            [
                'menu_id' => $menuA->id,
                'name' => 'Nasi Goreng Lama',
                'quantity' => 2,
                'revenue' => 40000,
            ],
        ], $response->json('data.top_menus'));
    }

    public function test_top_menus_returns_at_most_ten_best_sellers(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menus = [];
        $items = [];

        for ($index = 1; $index <= 11; $index++) {
            $menu = $this->createMenu($restaurant, $category, "Menu {$index}", 1000);
            $menus[] = $menu;
            $items[] = [
                'menu' => $menu,
                'quantity' => 12 - $index,
                'price' => 1000,
                'subtotal' => (12 - $index) * 1000,
            ];
        }

        $this->createOrder($restaurant, '2026-01-11 03:00:00', 100000, 'cash', 'paid', 'confirmed', $items);

        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));

        $response = $this->getJson('/api/admin/reports/sales?from=2026-01-11&to=2026-01-11')
            ->assertOk();

        $topMenus = $response->json('data.top_menus');

        $this->assertCount(10, $topMenus);
        $this->assertSame($menus[0]->id, $topMenus[0]['menu_id']);
        $this->assertSame(11, $topMenus[0]['quantity']);
        $this->assertSame($menus[9]->id, $topMenus[9]['menu_id']);
        $this->assertSame(2, $topMenus[9]['quantity']);
        $this->assertNotContains($menus[10]->id, array_column($topMenus, 'menu_id'));
    }

    public function test_order_creation_stores_menu_name_snapshot_on_order_item(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category, 'Nasi Goreng', 20000);
        $table = $this->createTable($restaurant);

        $this->postJson("/api/t/{$table->token}/orders", [
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'payment_method' => 'cash',
            'items' => [
                ['menu_id' => $menu->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $item = DB::table('order_items')->firstOrFail();

        $this->assertSame('Nasi Goreng', $item->menu_name);
        $this->assertEquals(20000, (float) $item->price);
    }

    public function test_report_query_count_does_not_grow_with_number_of_orders(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $this->createOrder($restaurant, '2026-01-01 03:00:00', 10000);

        Sanctum::actingAs($this->createStaff($restaurant, 'admin'));
        $url = '/api/admin/reports/sales?from=2026-01-01&to=2026-01-03';

        $this->getJson($url)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.summary.orders_count', 1);

        $queryCountWithOneOrder = count(DB::getQueryLog());

        for ($index = 0; $index < 15; $index++) {
            $this->createOrder($restaurant, '2026-01-02 03:00:00', 10000);
        }

        DB::flushQueryLog();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.summary.orders_count', 16);

        $queryCountWithManyOrders = count(DB::getQueryLog());

        DB::disableQueryLog();

        $this->assertSame($queryCountWithOneOrder, $queryCountWithManyOrders);
    }
}
