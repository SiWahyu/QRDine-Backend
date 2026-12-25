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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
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

    private function createCategory(Restaurant $restaurant, string $name = 'Makanan', ?string $slug = null): Category
    {
        return Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => $name,
            'slug' => $slug ?? Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function createMenu(Restaurant $restaurant, Category $category, string $name = 'Nasi Goreng', ?string $slug = null): Menu
    {
        return Menu::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug ?? Str::slug($name),
            'description' => 'Enak',
            'price' => 20000,
            'image' => 'menus/test.jpg',
            'is_available' => true,
        ]);
    }

    private function createTable(Restaurant $restaurant, string $number = 'A-01', ?string $token = null): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => $token ?? Str::random(32),
        ]);
    }

    private function createOrder(Restaurant $restaurant, Table $table, Menu $menu): Order
    {
        $order = Order::create([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'order_number' => 'ORD-' . Str::random(10),
            'payment_method' => 'online',
            'payment_status' => 'pending',
            'status' => 'pending',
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

    private function createStaff(Restaurant $restaurant, string $role = 'admin'): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_staff_cannot_access_other_restaurant_data(): void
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

        $staffA = $this->createStaff($restaurantA);
        Sanctum::actingAs($staffA);

        $this->getJson('/api/admin/categories')
            ->assertOk()
            ->assertJsonFragment(['id' => $categoryA->id])
            ->assertJsonMissing(['id' => $categoryB->id]);

        $this->getJson("/api/admin/categories/{$categoryB->id}")->assertNotFound();
        $this->putJson("/api/admin/categories/{$categoryB->id}", [
            'name' => 'Hacked',
            'is_active' => true,
        ])->assertNotFound();

        $this->getJson('/api/admin/menus')
            ->assertOk()
            ->assertJsonFragment(['id' => $menuA->id])
            ->assertJsonMissing(['id' => $menuB->id]);

        $this->getJson("/api/admin/menus/{$menuB->id}")->assertNotFound();
        $this->putJson("/api/admin/menus/{$menuB->id}", [
            'category_id' => $categoryA->id,
            'name' => 'Hacked',
            'price' => 1000,
            'is_available' => true,
        ])->assertNotFound();

        $this->getJson('/api/admin/tables')
            ->assertOk()
            ->assertJsonFragment(['id' => $tableA->id])
            ->assertJsonMissing(['id' => $tableB->id]);

        $this->getJson("/api/admin/tables/{$tableB->id}")->assertNotFound();
        $this->putJson("/api/admin/tables/{$tableB->id}", [
            'number' => 'Hacked',
        ])->assertNotFound();

        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonFragment(['id' => $orderA->id])
            ->assertJsonMissing(['id' => $orderB->id]);

        $this->assertNull(Category::find($categoryB->id));
        $this->assertNull(Menu::find($menuB->id));
        $this->assertNull(Table::find($tableB->id));
        $this->assertNull(Order::find($orderB->id));

        $this->assertNotNull(Category::withoutGlobalScopes()->find($categoryB->id));
        $this->assertNotNull(Menu::withoutGlobalScopes()->find($menuB->id));
        $this->assertNotNull(Table::withoutGlobalScopes()->find($tableB->id));
        $this->assertNotNull(Order::withoutGlobalScopes()->find($orderB->id));
    }

    public function test_staff_without_restaurant_is_forbidden(): void
    {
        $user = User::factory()->create(['restaurant_id' => null]);
        $user->assignRole('admin');
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/categories')->assertForbidden();
    }

    public function test_table_token_only_shows_same_restaurant_menu(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $categoryA = $this->createCategory($restaurantA, 'Kategori A');
        $categoryB = $this->createCategory($restaurantB, 'Kategori B');
        $menuA = $this->createMenu($restaurantA, $categoryA, 'Menu A');
        $menuB = $this->createMenu($restaurantB, $categoryB, 'Menu B');
        $tableA = $this->createTable($restaurantA, 'A-01');

        $this->getJson("/api/t/{$tableA->token}/menus")
            ->assertOk()
            ->assertJsonFragment(['id' => $menuA->id])
            ->assertJsonMissing(['id' => $menuB->id]);

        $this->getJson("/api/t/{$tableA->token}/categories")
            ->assertOk()
            ->assertJsonFragment(['id' => $categoryA->id])
            ->assertJsonMissing(['id' => $categoryB->id]);
    }

    public function test_two_restaurants_can_have_same_slug_and_table_number(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $categoryA = $this->createCategory($restaurantA, 'Makanan', 'makanan');
        $categoryB = $this->createCategory($restaurantB, 'Makanan', 'makanan');
        $menuA = $this->createMenu($restaurantA, $categoryA, 'Nasi Goreng', 'nasi-goreng');
        $menuB = $this->createMenu($restaurantB, $categoryB, 'Nasi Goreng', 'nasi-goreng');
        $tableA = $this->createTable($restaurantA, 'A-01');
        $tableB = $this->createTable($restaurantB, 'A-01');

        $this->assertDatabaseCount('categories', 2);
        $this->assertDatabaseCount('menus', 2);
        $this->assertDatabaseCount('tables', 2);
        $this->assertSame('makanan', $categoryA->slug);
        $this->assertSame('makanan', $categoryB->slug);
        $this->assertSame('nasi-goreng', $menuA->slug);
        $this->assertSame('nasi-goreng', $menuB->slug);
        $this->assertSame('A-01', $tableA->number);
        $this->assertSame('A-01', $tableB->number);

        Storage::fake('public');
        Sanctum::actingAs($this->createStaff($restaurantA));

        $this->postJson('/api/admin/categories', [
            'name' => 'Snack',
            'is_active' => true,
        ])->assertStatus(201);

        Sanctum::actingAs($this->createStaff($restaurantB));

        $this->postJson('/api/admin/categories', [
            'name' => 'Snack',
            'is_active' => true,
        ])->assertStatus(201);

        $this->postJson('/api/admin/tables', [
            'number' => 'C-01',
        ])->assertStatus(201);
    }

    public function test_order_rejects_menu_from_another_restaurant(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $categoryA = $this->createCategory($restaurantA);
        $categoryB = $this->createCategory($restaurantB, 'Kategori B');
        $menuA = $this->createMenu($restaurantA, $categoryA);
        $menuB = $this->createMenu($restaurantB, $categoryB, 'Menu B');
        $tableA = $this->createTable($restaurantA, 'A-01');

        $this->postJson("/api/t/{$tableA->token}/orders", [
            'table_id' => $tableA->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'payment_method' => 'cash',
            'items' => [
                ['menu_id' => $menuB->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('orders', 0);

        $this->postJson("/api/t/{$tableA->token}/orders", [
            'table_id' => $tableA->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'payment_method' => 'cash',
            'items' => [
                ['menu_id' => $menuA->id, 'quantity' => 1],
            ],
        ])->assertStatus(201);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_tenant_models_return_empty_without_active_tenant(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);
        $this->createOrder($restaurant, $table, $menu);

        app(CurrentRestaurant::class)->set(null);

        $this->assertSame(0, Category::count());
        $this->assertSame(0, Menu::count());
        $this->assertSame(0, Table::count());
        $this->assertSame(0, Order::count());

        $this->assertSame(1, Category::withoutGlobalScopes()->count());
        $this->assertSame(1, Menu::withoutGlobalScopes()->count());
        $this->assertSame(1, Table::withoutGlobalScopes()->count());
        $this->assertSame(1, Order::withoutGlobalScopes()->count());
    }

    public function test_deleting_menu_and_table_keeps_order_history(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);
        $order = $this->createOrder($restaurant, $table, $menu);

        $menu->delete();
        $table->delete();

        $this->assertSoftDeleted('menus', ['id' => $menu->id]);
        $this->assertSoftDeleted('tables', ['id' => $table->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'menu_id' => $menu->id]);

        app(CurrentRestaurant::class)->set($restaurant->id);

        $order = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertNotNull($order->table);
        $this->assertNotNull($order->items->first()->menu);

        $this->expectException(QueryException::class);
        $menu->forceDelete();
    }

    public function test_midtrans_webhook_finds_order_without_active_tenant(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);
        $order = $this->createOrder($restaurant, $table, $menu);

        config()->set('midtrans.server_key', 'test-server-key');

        app(CurrentRestaurant::class)->set(null);

        $signature = hash(
            'sha512',
            $order->order_number . '200' . '23000.00' . 'test-server-key'
        );

        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '23000.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ])->assertOk();

        $updatedOrder = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertSame('paid', $updatedOrder->payment_status);
        $this->assertSame('confirmed', $updatedOrder->status);
        $this->assertNull(app(CurrentRestaurant::class)->id());
    }
}
