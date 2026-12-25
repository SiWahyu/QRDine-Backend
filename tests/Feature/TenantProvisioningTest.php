<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Database\Seeders\RestaurantSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CurrentRestaurant::class)->set(null);

        foreach (['super_admin', 'admin', 'kitchen', 'cashier', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function createRestaurant(string $name, bool $isActive = true): Restaurant
    {
        return Restaurant::factory()->create([
            'name' => $name,
            'slug' => Restaurant::generateUniqueSlug($name),
            'tax_percentage' => 10,
            'service_charge' => 5,
            'is_active' => $isActive,
        ]);
    }

    private function createStaff(Restaurant $restaurant, string $role = 'admin'): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create(['restaurant_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function createTable(Restaurant $restaurant, string $number = 'A-01', ?string $token = null): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => $token ?? Str::random(32),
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

    private function createMenu(Restaurant $restaurant, Category $category, string $name = 'Nasi Goreng'): Menu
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

    private function createOrder(Restaurant $restaurant, Table $table): Order
    {
        return Order::create([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'order_number' => 'ORD-'.Str::random(10),
            'payment_method' => 'online',
            'payment_status' => 'pending',
            'status' => 'pending',
            'subtotal' => 20000,
            'tax_amount' => 2000,
            'service_amount' => 1000,
            'total' => 23000,
        ]);
    }

    private function restaurantPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Warung Baru',
            'tax_percentage' => 10,
            'service_charge' => 5,
            'phone' => '021-5550101',
            'address' => 'Jl. Baru No. 1',
            'owner_name' => 'Owner Baru',
            'owner_email' => 'owner-baru@contoh.test',
            'owner_password' => 'rahasia123',
        ], $overrides);
    }

    public function test_seeders_create_super_admin_and_restaurant_owners(): void
    {
        Role::query()->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed([RoleSeeder::class, RestaurantSeeder::class, UserSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@contoh.test')->firstOrFail();
        $this->assertNull($superAdmin->restaurant_id);
        $this->assertTrue($superAdmin->hasRole('super_admin'));
        $this->assertFalse($superAdmin->hasRole('admin'));

        $warung = Restaurant::query()->where('name', 'Warung Sejahtera')->firstOrFail();
        $owner = User::query()->where('email', 'owner-1@contoh.test')->firstOrFail();

        $this->assertSame('warung-sejahtera', $warung->slug);
        $this->assertTrue($warung->is_active);
        $this->assertSame('Asia/Jakarta', $warung->timezone);
        $this->assertSame($owner->id, $warung->owner_id);
        $this->assertTrue($owner->hasRole('admin'));
        $this->assertSame($warung->id, $owner->restaurant_id);
    }

    public function test_superadmin_can_create_restaurant_owner_and_first_table(): void
    {
        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $response = $this->postJson('/api/superadmin/restaurants', $this->restaurantPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Warung Baru')
            ->assertJsonPath('data.slug', 'warung-baru')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.owner.email', 'owner-baru@contoh.test')
            ->assertJsonPath('data.tables_count', 1)
            ->assertJsonPath('data.menus_count', 0)
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.orders_count', 0);

        $restaurantId = $response->json('data.id');
        $owner = User::query()->where('email', 'owner-baru@contoh.test')->firstOrFail();

        $this->assertSame($restaurantId, $owner->restaurant_id);
        $this->assertTrue($owner->hasRole('admin'));
        $this->assertDatabaseHas('restaurants', [
            'id' => $restaurantId,
            'slug' => 'warung-baru',
            'owner_id' => $owner->id,
            'is_active' => 1,
        ]);

        $table = Table::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->firstOrFail();

        $this->assertSame('1', $table->number);
        $this->assertSame(32, strlen($table->token));

        $this->getJson("/api/t/{$table->token}/menus")->assertOk();
    }

    public function test_superadmin_creation_generates_unique_slug_and_validates_input(): void
    {
        $this->createRestaurant('Kedai Sama');
        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $this->postJson('/api/superadmin/restaurants', $this->restaurantPayload([
            'name' => 'Kedai Sama',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.slug', 'kedai-sama-2');

        $beforeCount = Restaurant::query()->count();

        $this->postJson('/api/superadmin/restaurants', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'name',
                'tax_percentage',
                'service_charge',
                'owner_name',
                'owner_email',
                'owner_password',
            ]);

        $this->postJson('/api/superadmin/restaurants', $this->restaurantPayload([
            'owner_email' => $superAdmin->email,
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['owner_email']);

        $this->assertSame($beforeCount, Restaurant::query()->count());
    }

    public function test_superadmin_role_is_required_for_superadmin_endpoints(): void
    {
        $this->getJson('/api/superadmin/restaurants')->assertUnauthorized();

        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        Sanctum::actingAs($admin);
        $this->getJson('/api/superadmin/restaurants')->assertForbidden();

        $customer = User::factory()->create(['restaurant_id' => null]);
        $customer->assignRole('customer');
        Sanctum::actingAs($customer);
        $this->getJson('/api/superadmin/restaurants')->assertForbidden();

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/superadmin/restaurants')->assertOk();
    }

    public function test_superadmin_can_list_show_update_and_toggle_restaurant_status(): void
    {
        $restaurantA = $this->createRestaurant('Restoran Aktif');
        $restaurantB = $this->createRestaurant('Restoran Nonaktif', false);

        $staffA1 = $this->createStaff($restaurantA, 'admin');
        $this->createStaff($restaurantA, 'kitchen');
        $this->createStaff($restaurantB, 'admin');
        $restaurantA->update(['owner_id' => $staffA1->id]);

        $categoryA1 = $this->createCategory($restaurantA, 'Makanan');
        $categoryA2 = $this->createCategory($restaurantA, 'Minuman');
        $this->createMenu($restaurantA, $categoryA1, 'Menu 1');
        $this->createMenu($restaurantA, $categoryA2, 'Menu 2');

        $tableA1 = $this->createTable($restaurantA, 'A-01');
        $this->createTable($restaurantA, 'A-02');
        $this->createTable($restaurantB, 'B-01');
        $this->createOrder($restaurantA, $tableA1);

        app(CurrentRestaurant::class)->set(null);
        Sanctum::actingAs($this->createSuperAdmin());

        $response = $this->getJson('/api/superadmin/restaurants')->assertOk();

        $restaurants = collect($response->json('data'));
        $this->assertCount(2, $restaurants);

        $dataA = $restaurants->firstWhere('id', $restaurantA->id);
        $this->assertSame(2, $dataA['tables_count']);
        $this->assertSame(2, $dataA['menus_count']);
        $this->assertSame(2, $dataA['users_count']);
        $this->assertSame(1, $dataA['orders_count']);
        $this->assertSame($staffA1->name, $dataA['owner']['name']);

        $this->getJson('/api/superadmin/restaurants?is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $restaurantB->id);

        $this->getJson('/api/superadmin/restaurants?search=Kopi')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/superadmin/restaurants/{$restaurantA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $restaurantA->id)
            ->assertJsonPath('data.tables_count', 2);

        $this->patchJson("/api/superadmin/restaurants/{$restaurantA->id}", [
            'name' => 'Restoran Diperbarui',
            'tax_percentage' => 12,
            'timezone' => 'Asia/Makassar',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Restoran Diperbarui')
            ->assertJsonPath('data.tax_percentage', 12)
            ->assertJsonPath('data.timezone', 'Asia/Makassar');

        $this->assertDatabaseHas('restaurants', [
            'id' => $restaurantA->id,
            'name' => 'Restoran Diperbarui',
            'slug' => $restaurantA->slug,
            'timezone' => 'Asia/Makassar',
        ]);

        $this->patchJson("/api/superadmin/restaurants/{$restaurantA->id}", [
            'timezone' => 'Invalid/Zone',
        ])->assertStatus(422)->assertJsonValidationErrors(['timezone']);

        $this->patchJson("/api/superadmin/restaurants/{$restaurantA->id}/status", [
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('restaurants', [
            'id' => $restaurantA->id,
            'is_active' => 0,
        ]);
    }

    public function test_inactive_restaurant_blocks_staff_and_public_table_access(): void
    {
        $inactiveRestaurant = $this->createRestaurant('Restoran Tutup', false);
        $activeRestaurant = $this->createRestaurant('Restoran Buka', true);

        $inactiveStaff = $this->createStaff($inactiveRestaurant, 'admin');
        $inactiveTable = $this->createTable($inactiveRestaurant);
        $activeStaff = $this->createStaff($activeRestaurant, 'admin');
        $activeTable = $this->createTable($activeRestaurant);

        Sanctum::actingAs($inactiveStaff);
        $this->getJson('/api/admin/categories')
            ->assertForbidden()
            ->assertJsonPath('message', 'Restoran tidak aktif')
            ->assertJsonPath('code', 'restaurant_inactive');

        Sanctum::actingAs($activeStaff);
        $this->getJson('/api/admin/categories')->assertOk();

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$inactiveTable->token}/menus")
            ->assertForbidden()
            ->assertJsonPath('message', 'Restoran sedang tidak aktif')
            ->assertJsonPath('code', 'restaurant_inactive');
        $this->getJson("/api/tables/{$inactiveTable->token}")
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');

        $this->getJson("/api/t/{$activeTable->token}/menus")->assertOk();
        $this->getJson("/api/tables/{$activeTable->token}")->assertOk();
    }

    public function test_inactive_restaurant_returns_code_for_login_me_and_all_staff_areas(): void
    {
        $inactiveRestaurant = $this->createRestaurant('Restoran Tutup', false);
        $admin = $this->createStaff($inactiveRestaurant, 'admin');
        $kitchen = $this->createStaff($inactiveRestaurant, 'kitchen');
        $cashier = $this->createStaff($inactiveRestaurant, 'cashier');
        $table = $this->createTable($inactiveRestaurant);
        $order = $this->createOrder($inactiveRestaurant, $table);

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Restoran tidak aktif')
            ->assertJsonPath('code', 'restaurant_inactive');

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/categories')
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'Restoran tidak aktif')
            ->assertJsonPath('code', 'restaurant_inactive');

        Sanctum::actingAs($kitchen);
        $this->getJson('/api/kitchen/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');

        Sanctum::actingAs($cashier);
        $this->getJson("/api/cashier/orders/{$order->order_number}")
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'restaurant_inactive');

        $superAdmin = $this->createSuperAdmin();
        $customer = User::factory()->forRestaurant($inactiveRestaurant->id)->create();
        $customer->assignRole('customer');

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/auth/login', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/auth/login', [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertOk();

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/me')->assertOk();

        Sanctum::actingAs($customer);
        $this->getJson('/api/me')->assertOk();

        $activeRestaurant = $this->createRestaurant('Restoran Buka');
        $activeKitchen = $this->createStaff($activeRestaurant, 'kitchen');
        $activeAdmin = $this->createStaff($activeRestaurant, 'admin');

        Sanctum::actingAs($activeKitchen);
        $this->getJson('/api/admin/users')
            ->assertForbidden()
            ->assertJsonMissingPath('code');

        Sanctum::actingAs($activeAdmin);
        $this->getJson('/api/kitchen/orders')
            ->assertForbidden()
            ->assertJsonMissingPath('code');

        $inactiveRestaurant->update(['is_active' => true]);

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertOk();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/categories')->assertOk();
        $this->getJson('/api/me')->assertOk();

        Sanctum::actingAs($kitchen);
        $this->getJson('/api/kitchen/orders')->assertOk();

        Sanctum::actingAs($cashier);
        $this->getJson("/api/cashier/orders/{$order->order_number}")->assertOk();

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$table->token}/menus")->assertOk();
        $this->getJson("/api/tables/{$table->token}")->assertOk();
    }

    public function test_inactive_restaurant_does_not_block_midtrans_webhook(): void
    {
        $restaurant = $this->createRestaurant('Restoran Tutup', false);
        $category = $this->createCategory($restaurant);
        $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);
        $order = $this->createOrder($restaurant, $table);

        config()->set('midtrans.server_key', 'test-server-key');
        app(CurrentRestaurant::class)->set(null);

        $signature = hash(
            'sha512',
            $order->order_number.'200'.'23000.00'.'test-server-key'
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
    }

    public function test_self_signup_respects_configuration_flag(): void
    {
        config()->set('tenancy.self_signup', false);

        $this->postJson('/api/auth/register-restaurant', $this->restaurantPayload())
            ->assertNotFound();

        $this->assertDatabaseCount('restaurants', 0);

        config()->set('tenancy.self_signup', true);

        $this->postJson('/api/auth/register-restaurant', $this->restaurantPayload())
            ->assertCreated()
            ->assertJsonPath('data.restaurant.slug', 'warung-baru')
            ->assertJsonPath('data.owner.email', 'owner-baru@contoh.test')
            ->assertJsonPath('data.owner.role', 'admin');

        $restaurant = Restaurant::query()->where('slug', 'warung-baru')->firstOrFail();
        $owner = User::query()->where('email', 'owner-baru@contoh.test')->firstOrFail();

        $this->assertSame($restaurant->id, $owner->restaurant_id);
        $this->assertSame($owner->id, $restaurant->owner_id);
        $this->assertTrue($owner->hasRole('admin'));
        $this->assertDatabaseHas('tables', ['restaurant_id' => $restaurant->id, 'number' => '1']);
    }

    public function test_admin_can_fetch_own_restaurant_settings(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $restaurantA->update([
            'logo' => 'logos/a.png',
            'tax_percentage' => 10,
            'service_charge' => 5,
            'phone' => '021-A',
            'address' => 'Jl. Restoran A',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
        $restaurantB->update([
            'logo' => 'logos/b.png',
            'phone' => '021-B',
            'address' => 'Jl. Restoran B',
        ]);

        $adminA = $this->createStaff($restaurantA, 'admin');
        $adminB = $this->createStaff($restaurantB, 'admin');

        Sanctum::actingAs($adminA);

        $response = $this->getJson('/api/admin/restaurant')
            ->assertOk()
            ->assertJsonPath('data.id', $restaurantA->id)
            ->assertJsonPath('data.name', 'Restoran A')
            ->assertJsonPath('data.slug', $restaurantA->slug)
            ->assertJsonPath('data.logo', Storage::url('logos/a.png'))
            ->assertJsonPath('data.tax_percentage', 10)
            ->assertJsonPath('data.service_charge', 5)
            ->assertJsonPath('data.phone', '021-A')
            ->assertJsonPath('data.address', 'Jl. Restoran A')
            ->assertJsonPath('data.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.owner')
            ->assertJsonMissingPath('data.tables_count')
            ->assertJsonMissingPath('data.menus_count')
            ->assertJsonMissingPath('data.users_count')
            ->assertJsonMissingPath('data.orders_count');

        $actualKeys = array_keys($response->json('data'));
        $expectedKeys = [
            'id',
            'name',
            'slug',
            'logo',
            'tax_percentage',
            'service_charge',
            'phone',
            'address',
            'is_active',
            'timezone',
        ];
        sort($actualKeys);
        sort($expectedKeys);

        $this->assertSame($expectedKeys, $actualKeys);
        $this->assertStringNotContainsString('Restoran B', $response->getContent());
        $this->assertStringNotContainsString('021-B', $response->getContent());

        Sanctum::actingAs($adminB);

        $this->getJson('/api/admin/restaurant')
            ->assertOk()
            ->assertJsonPath('data.id', $restaurantB->id)
            ->assertJsonPath('data.name', 'Restoran B')
            ->assertJsonPath('data.logo', Storage::url('logos/b.png'));
    }

    public function test_restaurant_settings_show_requires_admin_role_and_auth(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        $kitchen = $this->createStaff($restaurant, 'kitchen');
        $cashier = $this->createStaff($restaurant, 'cashier');

        $customer = User::factory()->create(['restaurant_id' => null]);
        $customer->assignRole('customer');

        $this->getJson('/api/admin/restaurant')->assertUnauthorized();

        Sanctum::actingAs($kitchen);
        $this->getJson('/api/admin/restaurant')->assertForbidden();

        Sanctum::actingAs($cashier);
        $this->getJson('/api/admin/restaurant')->assertForbidden();

        Sanctum::actingAs($customer);
        $this->getJson('/api/admin/restaurant')->assertForbidden();

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/admin/restaurant')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/restaurant')
            ->assertOk()
            ->assertJsonPath('data.id', $restaurant->id);
    }

    public function test_restaurant_admin_can_update_own_settings_without_escalating_fields(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $ownerA = $this->createStaff($restaurantA, 'admin');
        $kitchenA = $this->createStaff($restaurantA, 'kitchen');
        $cashierA = $this->createStaff($restaurantA, 'cashier');

        Sanctum::actingAs($ownerA);
        app(CurrentRestaurant::class)->set(null);

        $this->patchJson('/api/admin/restaurant', [
            'name' => 'Restoran A Baru',
            'logo' => 'logos/a.png',
            'tax_percentage' => 11,
            'service_charge' => 7,
            'phone' => '021-999',
            'address' => 'Jl. Baru',
            'is_active' => false,
            'timezone' => 'UTC',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Restoran A Baru')
            ->assertJsonPath('data.tax_percentage', 11)
            ->assertJsonPath('data.service_charge', 7)
            ->assertJsonPath('data.logo', Storage::url('logos/a.png'))
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.timezone', 'Asia/Jakarta');

        $this->assertDatabaseHas('restaurants', [
            'id' => $restaurantA->id,
            'name' => 'Restoran A Baru',
            'is_active' => 1,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->assertDatabaseHas('restaurants', [
            'id' => $restaurantB->id,
            'name' => 'Restoran B',
        ]);

        $this->patchJson('/api/admin/restaurant', [
            'tax_percentage' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors(['tax_percentage']);

        Sanctum::actingAs($kitchenA);
        $this->patchJson('/api/admin/restaurant', ['name' => 'Hacked'])->assertForbidden();

        Sanctum::actingAs($cashierA);
        $this->patchJson('/api/admin/restaurant', ['name' => 'Hacked'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/admin/restaurant', ['name' => 'Hacked'])->assertUnauthorized();
    }

    public function test_admin_can_regenerate_own_table_token_but_not_other_restaurant_table(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $ownerA = $this->createStaff($restaurantA, 'admin');
        $kitchenA = $this->createStaff($restaurantA, 'kitchen');
        $tableA = $this->createTable($restaurantA, 'A-01');
        $tableB = $this->createTable($restaurantB, 'B-01');
        $oldTokenA = $tableA->token;
        $oldTokenB = $tableB->token;

        Sanctum::actingAs($kitchenA);
        $this->postJson("/api/admin/tables/{$tableA->id}/regenerate-token")->assertForbidden();

        Sanctum::actingAs($ownerA);
        $response = $this->postJson("/api/admin/tables/{$tableA->id}/regenerate-token")
            ->assertOk()
            ->assertJsonPath('data.id', $tableA->id)
            ->assertJsonPath('data.number', 'A-01');

        $newTokenA = $response->json('data.token');
        $this->assertNotSame($oldTokenA, $newTokenA);
        $this->assertSame(32, strlen($newTokenA));
        $this->assertStringContainsString($newTokenA, $response->json('data.qr_url'));
        $this->assertDatabaseHas('tables', ['id' => $tableA->id, 'token' => $newTokenA]);

        $this->postJson("/api/admin/tables/{$tableB->id}/regenerate-token")->assertNotFound();
        $this->assertDatabaseHas('tables', ['id' => $tableB->id, 'token' => $oldTokenB]);

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$oldTokenA}/menus")->assertNotFound();
        $this->getJson("/api/t/{$newTokenA}/menus")->assertOk();
    }

    public function test_admin_cannot_assign_super_admin_role_to_staff(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $owner = $this->createStaff($restaurant, 'admin');

        Sanctum::actingAs($owner);

        $this->postJson('/api/admin/users', [
            'name' => 'Wannabe Super',
            'email' => 'wannabe@contoh.test',
            'password' => 'password123',
            'role' => 'super_admin',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'wannabe@contoh.test']);
    }

    public function test_superadmin_can_login_and_fetch_profile_without_restaurant(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $response = $this->postJson('/api/auth/login', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'super_admin');

        $token = $response->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'super_admin')
            ->assertJsonPath('user.restaurant_id', null)
            ->assertJsonPath('user.restaurant_name', null);
    }
}
