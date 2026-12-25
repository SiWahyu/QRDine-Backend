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
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantCheckoutIsolationTest extends TestCase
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

    private function createRestaurant(string $name): Restaurant
    {
        return Restaurant::factory()->create([
            'name' => $name,
            'tax_percentage' => 10,
            'service_charge' => 5,
        ]);
    }

    private function createCategory(Restaurant $restaurant, string $name): Category
    {
        return Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function createMenu(Restaurant $restaurant, Category $category, string $name): Menu
    {
        return Menu::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => 'Enak',
            'price' => 20000,
            'image' => 'menus/test.jpg',
            'is_available' => true,
        ]);
    }

    private function createTable(Restaurant $restaurant, string $number): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => Str::random(32),
        ]);
    }

    private function createOrder(
        Restaurant $restaurant,
        Table $table,
        Menu $menu,
        string $paymentMethod = 'cash',
        string $status = 'pending',
        string $paymentStatus = 'pending',
    ): Order {
        $order = Order::create([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'order_number' => 'ORD-' . Str::random(10),
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'status' => $status,
            'subtotal' => 20000,
            'tax_amount' => 2000,
            'service_amount' => 1000,
            'total' => 23000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'menu_id' => $menu->id,
            'quantity' => 1,
            'price' => 20000,
            'subtotal' => 20000,
        ]);

        return $order;
    }

    private function createStaff(Restaurant $restaurant, string $role): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create([
            'password' => bcrypt('password'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function login(string $email): string
    {
        $token = $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => 'password',
        ])->assertOk()->json('data.token');

        $this->resetAuthState();

        return $token;
    }

    private function resetAuthState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->flush();
    }

    /**
     * Simulate a fresh HTTP request (fresh auth guards) while preserving the
     * application-level CurrentRestaurant singleton to catch tenant state leaks.
     */
    private function requestAs(string $method, string $uri, ?string $token, array $data = []): TestResponse
    {
        $this->resetAuthState();

        $headers = $token === null ? [] : ['Authorization' => "Bearer {$token}"];

        return $this->json($method, $uri, $data, $headers);
    }

    /**
     * @return array{0: Restaurant, 1: Restaurant, 2: User, 3: User, 4: Order, 5: Order, 6: Table, 7: Table, 8: Menu, 9: Menu}
     */
    private function makeTwoTenants(): array
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $categoryA = $this->createCategory($restaurantA, 'Kategori A');
        $categoryB = $this->createCategory($restaurantB, 'Kategori B');
        $menuA = $this->createMenu($restaurantA, $categoryA, 'Menu A');
        $menuB = $this->createMenu($restaurantB, $categoryB, 'Menu B');
        $tableA = $this->createTable($restaurantA, 'A-01');
        $tableB = $this->createTable($restaurantB, 'B-01');
        $orderA = $this->createOrder($restaurantA, $tableA, $menuA);
        $orderB = $this->createOrder($restaurantB, $tableB, $menuB);

        $cashierA = $this->createStaff($restaurantA, 'cashier');
        $cashierB = $this->createStaff($restaurantB, 'cashier');

        return [
            $restaurantA,
            $restaurantB,
            $cashierA,
            $cashierB,
            $orderA,
            $orderB,
            $tableA,
            $tableB,
            $menuA,
            $menuB,
            $categoryA,
            $categoryB,
        ];
    }

    public function test_cashier_cannot_view_or_checkout_other_restaurant_order_both_directions(): void
    {
        [, , $cashierA, $cashierB, $orderA, $orderB] = $this->makeTwoTenants();

        $tokenA = $this->login($cashierA->email);
        $tokenB = $this->login($cashierB->email);

        $this->requestAs('GET', "/api/cashier/orders/{$orderB->order_number}", $tokenA)
            ->assertNotFound();

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderB->order_number}/checkout", $tokenA)
            ->assertNotFound();

        $this->assertSame('pending', $orderB->fresh()->status);
        $this->assertSame('pending', $orderB->fresh()->payment_status);

        $this->requestAs('GET', "/api/cashier/orders/{$orderA->order_number}", $tokenB)
            ->assertNotFound();

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderA->order_number}/checkout", $tokenB)
            ->assertNotFound();

        $this->assertSame('pending', $orderA->fresh()->status);
        $this->assertSame('pending', $orderA->fresh()->payment_status);

        $this->requestAs('GET', "/api/cashier/orders/{$orderA->order_number}", $tokenA)
            ->assertOk();

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderA->order_number}/checkout", $tokenA)
            ->assertOk();

        $this->assertSame('confirmed', $orderA->fresh()->status);
        $this->assertSame('paid', $orderA->fresh()->payment_status);
    }

    public function test_kitchen_cannot_update_other_restaurant_order(): void
    {
        [$restaurantA, $restaurantB, , , $orderA, $orderB] = $this->makeTwoTenants();

        $kitchenA = $this->createStaff($restaurantA, 'kitchen');
        $kitchenB = $this->createStaff($restaurantB, 'kitchen');

        $tokenA = $this->login($kitchenA->email);
        $tokenB = $this->login($kitchenB->email);

        $this->requestAs('PATCH', "/api/kitchen/orders/{$orderB->id}/status", $tokenA, ['status' => 'preparing'])
            ->assertNotFound();

        $this->assertSame('pending', $orderB->fresh()->status);

        $this->requestAs('PATCH', "/api/kitchen/orders/{$orderA->id}/status", $tokenB, ['status' => 'preparing'])
            ->assertNotFound();

        $this->assertSame('pending', $orderA->fresh()->status);

        $this->requestAs('PATCH', "/api/kitchen/orders/{$orderA->id}/status", $tokenA, ['status' => 'preparing'])
            ->assertOk();

        $this->assertSame('preparing', $orderA->fresh()->status);

        $this->requestAs('GET', '/api/kitchen/orders', $tokenA)
            ->assertOk()
            ->assertJsonFragment(['id' => $orderA->id])
            ->assertJsonMissing(['id' => $orderB->id]);
    }

    public function test_table_token_cannot_access_other_restaurant_order(): void
    {
        [, , , , $orderA, $orderB, $tableA] = $this->makeTwoTenants();

        $this->requestAs('GET', "/api/t/{$tableA->token}/orders/{$orderB->order_number}", null)
            ->assertNotFound();

        $this->requestAs('PATCH', "/api/t/{$tableA->token}/orders/{$orderB->order_number}/cancel", null)
            ->assertNotFound();

        $this->assertSame('pending', $orderB->fresh()->status);

        $this->requestAs('POST', "/api/t/{$tableA->token}/payments/{$orderB->order_number}/payment", null)
            ->assertNotFound();

        $this->requestAs('GET', "/api/t/{$tableA->token}/orders/{$orderA->order_number}", null)
            ->assertOk();
    }

    public function test_admin_order_list_is_isolated_across_sequential_requests(): void
    {
        [$restaurantA, $restaurantB, , , $orderA, $orderB] = $this->makeTwoTenants();

        $adminA = $this->createStaff($restaurantA, 'admin');
        $adminB = $this->createStaff($restaurantB, 'admin');

        $tokenA = $this->login($adminA->email);
        $tokenB = $this->login($adminB->email);

        $this->requestAs('GET', '/api/admin/orders', $tokenA)
            ->assertOk()
            ->assertJsonFragment(['id' => $orderA->id])
            ->assertJsonMissing(['id' => $orderB->id]);

        $this->requestAs('GET', '/api/admin/orders', $tokenB)
            ->assertOk()
            ->assertJsonFragment(['id' => $orderB->id])
            ->assertJsonMissing(['id' => $orderA->id]);

        $this->requestAs('GET', '/api/admin/orders', $tokenA)
            ->assertOk()
            ->assertJsonFragment(['id' => $orderA->id])
            ->assertJsonMissing(['id' => $orderB->id]);
    }

    public function test_order_cannot_be_checked_out_twice(): void
    {
        [, , $cashierA, , $orderA] = $this->makeTwoTenants();

        $tokenA = $this->login($cashierA->email);

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderA->order_number}/checkout", $tokenA)
            ->assertOk();

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderA->order_number}/checkout", $tokenA)
            ->assertStatus(422);
    }

    public function test_online_pending_order_cannot_be_checked_out_by_cashier(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant, 'Kategori A');
        $menu = $this->createMenu($restaurant, $category, 'Menu A');
        $table = $this->createTable($restaurant, 'A-01');
        $order = $this->createOrder($restaurant, $table, $menu, 'online');
        $cashier = $this->createStaff($restaurant, 'cashier');

        $token = $this->login($cashier->email);

        $this->requestAs('PATCH', "/api/cashier/orders/{$order->order_number}/checkout", $token)
            ->assertStatus(422);

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
    }


    public function test_admin_route_binding_is_isolated_both_directions(): void
    {
        [$restaurantA, $restaurantB, , , $orderA, $orderB, $tableA, $tableB, $menuA, $menuB, $categoryA, $categoryB] = $this->makeTwoTenants();

        $adminA = $this->createStaff($restaurantA, 'admin');
        $adminB = $this->createStaff($restaurantB, 'admin');

        $tokenA = $this->login($adminA->email);
        $tokenB = $this->login($adminB->email);

        $this->requestAs('GET', "/api/admin/categories/{$categoryB->id}", $tokenA)->assertNotFound();
        $this->requestAs('GET', "/api/admin/categories/{$categoryA->id}", $tokenB)->assertNotFound();
        $this->requestAs('PUT', "/api/admin/categories/{$categoryA->id}", $tokenB, [
            'name' => 'Hacked',
            'is_active' => true,
        ])->assertNotFound();
        $this->requestAs('GET', "/api/admin/categories/{$categoryA->id}", $tokenA)->assertOk();

        $this->requestAs('GET', "/api/admin/menus/{$menuB->id}", $tokenA)->assertNotFound();
        $this->requestAs('GET', "/api/admin/menus/{$menuA->id}", $tokenB)->assertNotFound();
        $this->requestAs('PUT', "/api/admin/menus/{$menuA->id}", $tokenB, [
            'category_id' => $categoryB->id,
            'name' => 'Hacked',
            'price' => 1000,
            'is_available' => true,
        ])->assertNotFound();
        $this->requestAs('GET', "/api/admin/menus/{$menuA->id}", $tokenA)->assertOk();

        $this->requestAs('GET', "/api/admin/tables/{$tableB->id}", $tokenA)->assertNotFound();
        $this->requestAs('GET', "/api/admin/tables/{$tableA->id}", $tokenB)->assertNotFound();
        $this->requestAs('PUT', "/api/admin/tables/{$tableA->id}", $tokenB, [
            'number' => 'Hacked',
        ])->assertNotFound();
        $this->requestAs('GET', "/api/admin/tables/{$tableA->id}", $tokenA)->assertOk();

        $this->assertSame($categoryA->name, $categoryA->fresh()->name);
        $this->assertSame($menuA->name, $menuA->fresh()->name);
        $this->assertSame($tableA->number, $tableA->fresh()->number);
    }

    public function test_current_restaurant_is_reset_after_requests_and_jobs(): void
    {
        [$restaurantA, $restaurantB, $cashierA, , $orderA, $orderB] = $this->makeTwoTenants();

        $tokenA = $this->login($cashierA->email);

        app(CurrentRestaurant::class)->set($restaurantB->id);

        $this->requestAs('PATCH', "/api/cashier/orders/{$orderB->order_number}/checkout", $tokenA)
            ->assertNotFound();

        $this->assertNull(app(CurrentRestaurant::class)->id());

        app(CurrentRestaurant::class)->set($restaurantB->id);

        (new \App\Jobs\SendOrderReceiptJob($orderA->id))->handle();

        $this->assertNull(app(CurrentRestaurant::class)->id());

        app(CurrentRestaurant::class)->set($restaurantB->id);

        (new \App\Jobs\ExpireCashOrderJob($orderA->id))->handle();

        $this->assertNull(app(CurrentRestaurant::class)->id());
    }

    public function test_me_returns_restaurant_for_staff_and_null_for_customer(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $cashier = $this->createStaff($restaurant, 'cashier');

        $token = $this->login($cashier->email);

        $this->requestAs('GET', '/api/me', $token)
            ->assertOk()
            ->assertJsonPath('user.name', $cashier->name)
            ->assertJsonPath('user.email', $cashier->email)
            ->assertJsonPath('user.role', 'cashier')
            ->assertJsonPath('user.restaurant_id', $restaurant->id)
            ->assertJsonPath('user.restaurant_name', $restaurant->name);

        $customer = User::factory()->create(['restaurant_id' => null]);
        $customer->assignRole('customer');
        $customerToken = $customer->createToken('auth_token')->plainTextToken;

        $this->requestAs('GET', '/api/me', $customerToken)
            ->assertOk()
            ->assertJsonPath('user.restaurant_id', null)
            ->assertJsonPath('user.restaurant_name', null);
    }
}
