<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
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

    private function createStaff(Restaurant $restaurant, string $role): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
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

    private function createTable(Restaurant $restaurant, string $number = 'A-01'): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => Str::random(32),
        ]);
    }

    private function userPayload(string $role, string $email, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Staff Baru',
            'email' => $email,
            'password' => 'password123',
            'role' => $role,
        ], $overrides);
    }

    public function test_kitchen_and_cashier_can_read_admin_lists_and_details(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);

        foreach (['kitchen', 'cashier'] as $role) {
            Sanctum::actingAs($this->createStaff($restaurant, $role));

            $this->getJson('/api/admin/categories')->assertOk();
            $this->getJson("/api/admin/categories/{$category->id}")->assertOk();
            $this->getJson('/api/admin/menus')->assertOk();
            $this->getJson("/api/admin/menus/{$menu->id}")->assertOk();
            $this->getJson('/api/admin/tables')->assertOk();
            $this->getJson("/api/admin/tables/{$table->id}")->assertOk();
            $this->getJson('/api/admin/orders')->assertOk();
        }
    }

    public function test_kitchen_and_cashier_cannot_mutate_master_data_or_manage_users(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant);
        $menu = $this->createMenu($restaurant, $category);
        $table = $this->createTable($restaurant);
        $target = $this->createStaff($restaurant, 'kitchen');

        foreach (['kitchen', 'cashier'] as $role) {
            Sanctum::actingAs($this->createStaff($restaurant, $role));

            $this->postJson('/api/admin/categories', [
                'name' => 'Snack',
                'is_active' => true,
            ])->assertForbidden();
            $this->putJson("/api/admin/categories/{$category->id}", [
                'name' => 'Hacked',
                'is_active' => true,
            ])->assertForbidden();

            $this->postJson('/api/admin/menus', [
                'category_id' => $category->id,
                'name' => 'Menu Baru',
                'price' => 10000,
                'is_available' => true,
            ])->assertForbidden();
            $this->putJson("/api/admin/menus/{$menu->id}", [
                'category_id' => $category->id,
                'name' => 'Hacked',
                'price' => 1000,
                'is_available' => true,
            ])->assertForbidden();

            $this->postJson('/api/admin/tables', [
                'number' => 'B-01',
            ])->assertForbidden();
            $this->putJson("/api/admin/tables/{$table->id}", [
                'number' => 'Hacked',
            ])->assertForbidden();

            $this->getJson('/api/admin/users')->assertForbidden();
            $this->postJson('/api/admin/users', $this->userPayload('cashier', 'blocked@example.com'))
                ->assertForbidden();
            $this->putJson("/api/admin/users/{$target->id}", $this->userPayload('cashier', $target->email))
                ->assertForbidden();
            $this->deleteJson("/api/admin/users/{$target->id}")->assertForbidden();
        }

        $this->assertSame('Makanan', $category->fresh()->name);
        $this->assertSame('Nasi Goreng', $menu->fresh()->name);
        $this->assertSame('A-01', $table->fresh()->number);
        $this->assertDatabaseCount('users', 3);
        $this->assertSame('kitchen', $target->fresh()->getRoleNames()->first());
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
    }

    public function test_admin_can_manage_master_data_and_users(): void
    {
        Storage::fake('public');

        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/categories', [
            'name' => 'Snack',
            'is_active' => true,
        ])->assertStatus(201);

        $category = Category::withoutGlobalScopes()->where('name', 'Snack')->firstOrFail();

        $this->putJson("/api/admin/categories/{$category->id}", [
            'name' => 'Snack Renamed',
            'is_active' => true,
        ])->assertOk();

        $this->postJson('/api/admin/menus', [
            'category_id' => $category->id,
            'name' => 'Kentang Goreng',
            'price' => 15000,
            'image' => UploadedFile::fake()->image('menu.jpg'),
            'is_available' => true,
        ])->assertStatus(201);

        $menu = Menu::withoutGlobalScopes()->where('name', 'Kentang Goreng')->firstOrFail();

        $this->putJson("/api/admin/menus/{$menu->id}", [
            'category_id' => $category->id,
            'name' => 'Kentang Goreng Spesial',
            'price' => 17000,
            'is_available' => true,
        ])->assertOk();

        $this->postJson('/api/admin/tables', [
            'number' => 'B-01',
        ])->assertStatus(201);

        $table = Table::withoutGlobalScopes()->where('number', 'B-01')->firstOrFail();

        $this->putJson("/api/admin/tables/{$table->id}", [
            'number' => 'B-02',
        ])->assertOk();

        $this->getJson('/api/admin/users')->assertOk();

        $this->postJson('/api/admin/users', $this->userPayload('cashier', 'cashier-new@example.com'))
            ->assertOk();

        $created = User::query()->where('email', 'cashier-new@example.com')->firstOrFail();

        $this->putJson("/api/admin/users/{$created->id}", $this->userPayload('kitchen', $created->email))
            ->assertOk();

        $this->deleteJson("/api/admin/users/{$created->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    public function test_store_user_forces_logged_in_admin_restaurant_and_ignores_request_value(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $adminA = $this->createStaff($restaurantA, 'admin');

        Sanctum::actingAs($adminA);

        $this->postJson('/api/admin/users', $this->userPayload('cashier', 'new-cashier@example.com', [
            'restaurant_id' => $restaurantB->id,
        ]))->assertOk();

        $created = User::query()->where('email', 'new-cashier@example.com')->firstOrFail();

        $this->assertSame($restaurantA->id, $created->restaurant_id);
        $this->assertSame('cashier', $created->getRoleNames()->first());
    }

    public function test_user_roles_are_limited_to_admin_kitchen_and_cashier(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        $target = $this->createStaff($restaurant, 'cashier');

        Sanctum::actingAs($admin);

        foreach (['customer', 'super_admin'] as $invalidRole) {
            $this->postJson('/api/admin/users', $this->userPayload(
                $invalidRole,
                "{$invalidRole}@example.com"
            ))->assertStatus(422)->assertJsonValidationErrors('role');

            $this->putJson("/api/admin/users/{$target->id}", $this->userPayload(
                $invalidRole,
                $target->email
            ))->assertStatus(422)->assertJsonValidationErrors('role');
        }

        $this->assertDatabaseCount('users', 2);
        $this->assertSame('cashier', $target->fresh()->getRoleNames()->first());

        $this->putJson("/api/admin/users/{$target->id}", $this->userPayload('admin', $target->email))
            ->assertOk();
        $this->assertSame('admin', $target->fresh()->getRoleNames()->first());
    }

    public function test_admin_cannot_update_or_delete_user_from_another_restaurant(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $adminA = $this->createStaff($restaurantA, 'admin');
        $staffB = $this->createStaff($restaurantB, 'cashier');

        Sanctum::actingAs($adminA);

        $this->putJson("/api/admin/users/{$staffB->id}", $this->userPayload(
            'kitchen',
            $staffB->email,
            ['name' => 'Hacked']
        ))->assertNotFound();

        $this->deleteJson("/api/admin/users/{$staffB->id}")->assertNotFound();

        $fresh = User::withoutGlobalScopes()->findOrFail($staffB->id);

        $this->assertSame($staffB->name, $fresh->name);
        $this->assertSame('cashier', $fresh->getRoleNames()->first());
        $this->assertSame($restaurantB->id, $fresh->restaurant_id);
    }

    public function test_admin_cannot_delete_self_or_demote_self(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->putJson("/api/admin/users/{$admin->id}", $this->userPayload(
            'kitchen',
            $admin->email,
            ['name' => 'Demoted']
        ))->assertForbidden();

        $fresh = $admin->fresh();
        $this->assertSame('admin', $fresh->getRoleNames()->first());
        $this->assertSame($admin->name, $fresh->name);

        $this->putJson("/api/admin/users/{$admin->id}", $this->userPayload(
            'admin',
            $admin->email,
            ['name' => 'Admin Renamed']
        ))->assertOk();
        $this->assertSame('Admin Renamed', $admin->fresh()->name);
    }

    public function test_admin_can_update_user_without_changing_password_when_password_is_omitted_or_empty(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        $target = $this->createStaff($restaurant, 'cashier');
        $originalHash = $target->password;

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$target->id}", [
            'name' => 'Updated Without Password',
            'email' => $target->email,
            'role' => 'kitchen',
        ])->assertOk();

        $fresh = $target->fresh();
        $this->assertSame($originalHash, $fresh->password);
        $this->assertSame('Updated Without Password', $fresh->name);
        $this->assertSame('kitchen', $fresh->getRoleNames()->first());

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/auth/login', [
            'email' => $target->email,
            'password' => 'password',
        ])->assertOk();

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$target->id}", [
            'name' => 'Updated With Empty Password',
            'email' => $target->email,
            'password' => '',
            'role' => 'cashier',
        ])->assertOk();

        $fresh = $target->fresh();
        $this->assertSame($originalHash, $fresh->password);
        $this->assertSame('Updated With Empty Password', $fresh->name);
        $this->assertSame('cashier', $fresh->getRoleNames()->first());
    }

    public function test_admin_can_update_user_password_when_provided(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        $target = $this->createStaff($restaurant, 'cashier');
        $originalHash = $target->password;

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$target->id}", [
            'name' => 'Password Updated',
            'email' => $target->email,
            'password' => 'newpassword123',
            'role' => 'cashier',
        ])->assertOk();

        $fresh = $target->fresh();
        $this->assertNotSame($originalHash, $fresh->password);
        $this->assertTrue(Hash::check('newpassword123', $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/auth/login', [
            'email' => $target->email,
            'password' => 'password',
        ])->assertUnauthorized();

        $this->postJson('/api/auth/login', [
            'email' => $target->email,
            'password' => 'newpassword123',
        ])->assertOk();
    }

    public function test_update_user_rejects_invalid_password_and_store_still_requires_password(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $admin = $this->createStaff($restaurant, 'admin');
        $target = $this->createStaff($restaurant, 'cashier');
        $originalHash = $target->password;

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$target->id}", [
            'name' => 'Invalid Password',
            'email' => $target->email,
            'password' => 'short',
            'role' => 'cashier',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertSame($originalHash, $target->fresh()->password);

        $this->postJson('/api/admin/users', [
            'name' => 'No Password',
            'email' => 'nopassword@example.com',
            'role' => 'cashier',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'nopassword@example.com']);
    }
}
