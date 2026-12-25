<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\Scopes\RestaurantScope;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CurrentRestaurant::class)->set(null);
        Storage::fake('public');

        foreach (['admin', 'kitchen', 'cashier', 'customer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function createStarterRestaurant(): Restaurant
    {
        $restaurant = Restaurant::factory()->create();
        $starter = PlanCatalog::firstOrCreate('starter');
        $restaurant->subscription->update([
            'plan_id' => $starter->id,
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_end' => null,
        ]);

        return $restaurant;
    }

    private function createStaff(Restaurant $restaurant, string $role): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    private function createCategory(Restaurant $restaurant): Category
    {
        return Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Makanan',
            'slug' => 'makanan',
            'is_active' => true,
        ]);
    }

    private function createTableRow(Restaurant $restaurant, string $number): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => Str::random(32),
        ]);
    }

    private function activeTableCount(Restaurant $restaurant): int
    {
        return Table::query()
            ->withoutGlobalScope(RestaurantScope::class)
            ->where('restaurant_id', $restaurant->id)
            ->count();
    }

    private function activeMenuCount(Restaurant $restaurant): int
    {
        return Menu::query()
            ->withoutGlobalScope(RestaurantScope::class)
            ->where('restaurant_id', $restaurant->id)
            ->count();
    }

    public function test_starter_table_limit_blocks_creation_but_allows_update_and_ignores_soft_deleted_rows(): void
    {
        $restaurant = $this->createStarterRestaurant();
        $admin = $this->createStaff($restaurant, 'admin');

        for ($index = 1; $index <= 5; $index++) {
            $this->createTableRow($restaurant, sprintf('T-%02d', $index));
        }

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/tables', ['number' => 'T-06'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('message', 'Batas paket tercapai: maksimal 5 meja.');
        $this->assertSame(5, $this->activeTableCount($restaurant));

        $firstTable = Table::query()
            ->withoutGlobalScope(RestaurantScope::class)
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->firstOrFail();

        $this->putJson("/api/admin/tables/{$firstTable->id}", ['number' => 'T-01-UPDATED'])
            ->assertOk();

        $firstTable->delete();

        $this->postJson('/api/admin/tables', ['number' => 'T-06'])
            ->assertCreated();
        $this->assertSame(5, $this->activeTableCount($restaurant));
        $this->assertDatabaseHas('tables', [
            'restaurant_id' => $restaurant->id,
            'number' => 'T-06',
            'deleted_at' => null,
        ]);
    }

    public function test_starter_menu_limit_checks_before_storing_image_and_ignores_soft_deleted_rows(): void
    {
        $restaurant = $this->createStarterRestaurant();
        $admin = $this->createStaff($restaurant, 'admin');
        $category = $this->createCategory($restaurant);

        for ($index = 1; $index <= 30; $index++) {
            Menu::create([
                'restaurant_id' => $restaurant->id,
                'category_id' => $category->id,
                'name' => "Menu {$index}",
                'slug' => "menu-{$index}",
                'description' => 'Enak',
                'price' => 10000,
                'image' => 'menus/test.jpg',
                'is_available' => true,
            ]);
        }

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/menus', [
            'category_id' => $category->id,
            'name' => 'Menu 31',
            'price' => 15000,
            'is_available' => true,
            'image' => UploadedFile::fake()->image('menu.jpg'),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('message', 'Batas paket tercapai: maksimal 30 menu.');

        $this->assertSame(30, $this->activeMenuCount($restaurant));
        $this->assertSame([], Storage::disk('public')->allFiles('menus'));

        $firstMenu = Menu::query()
            ->withoutGlobalScope(RestaurantScope::class)
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->firstOrFail();
        $firstMenu->delete();

        $this->postJson('/api/admin/menus', [
            'category_id' => $category->id,
            'name' => 'Menu 31',
            'price' => 15000,
            'is_available' => true,
            'image' => UploadedFile::fake()->image('menu.jpg'),
        ])->assertCreated();

        $this->assertSame(30, $this->activeMenuCount($restaurant));
        $this->assertDatabaseHas('menus', [
            'restaurant_id' => $restaurant->id,
            'name' => 'Menu 31',
            'deleted_at' => null,
        ]);
    }

    public function test_starter_user_limit_counts_all_staff_including_admin_and_blocks_store_only(): void
    {
        $restaurant = $this->createStarterRestaurant();
        $admin = $this->createStaff($restaurant, 'admin');
        $cashier = $this->createStaff($restaurant, 'cashier');
        $kitchen = $this->createStaff($restaurant, 'kitchen');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/users', [
            'name' => 'Staff Keempat',
            'email' => 'staff4@example.com',
            'password' => 'password123',
            'role' => 'cashier',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('message', 'Batas paket tercapai: maksimal 3 pengguna.');

        $this->assertSame(3, User::query()->where('restaurant_id', $restaurant->id)->count());
        $this->assertDatabaseMissing('users', ['email' => 'staff4@example.com']);

        $this->putJson("/api/admin/users/{$cashier->id}", [
            'name' => 'Kasir Diperbarui',
            'email' => $cashier->email,
            'role' => 'cashier',
        ])->assertOk();

        $this->deleteJson("/api/admin/users/{$kitchen->id}")->assertOk();

        $this->postJson('/api/admin/users', [
            'name' => 'Staff Keempat',
            'email' => 'staff4@example.com',
            'password' => 'password123',
            'role' => 'cashier',
        ])->assertOk();

        $this->assertSame(3, User::query()->where('restaurant_id', $restaurant->id)->count());
    }

    public function test_grace_permits_creation_pilot_is_unlimited_and_missing_subscription_is_blocked(): void
    {
        $restaurant = $this->createStarterRestaurant();
        $admin = $this->createStaff($restaurant, 'admin');
        $restaurant->subscription->update([
            'current_period_end' => now()->subDay(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/tables', ['number' => 'G-01'])
            ->assertCreated()
            ->assertHeader('X-Subscription-Status', 'grace');

        $pilot = PlanCatalog::firstOrCreate('pilot');
        $restaurant->subscription->update([
            'plan_id' => $pilot->id,
            'status' => 'active',
            'current_period_end' => null,
        ]);

        for ($index = 2; $index <= 5; $index++) {
            $this->createTableRow($restaurant, sprintf('P-%02d', $index));
        }

        $this->postJson('/api/admin/tables', ['number' => 'P-06'])
            ->assertCreated();
        $this->assertSame(6, $this->activeTableCount($restaurant));

        $restaurant->subscription()->delete();

        $this->postJson('/api/admin/tables', ['number' => 'X-01'])
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');
        $this->assertSame(6, $this->activeTableCount($restaurant));
    }
}
