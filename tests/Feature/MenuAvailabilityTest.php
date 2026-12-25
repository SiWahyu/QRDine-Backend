<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MenuAvailabilityTest extends TestCase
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
            'slug' => Restaurant::generateUniqueSlug($name),
            'tax_percentage' => 10,
            'service_charge' => 5,
            'is_active' => true,
        ]);
    }

    private function createCategory(Restaurant $restaurant, string $name, bool $isActive = true): Category
    {
        return Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'is_active' => $isActive,
        ]);
    }

    private function createMenu(
        Restaurant $restaurant,
        Category $category,
        string $name,
        bool $isAvailable = true,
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
            'is_available' => $isAvailable,
        ]);
    }

    private function createTable(Restaurant $restaurant): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => 'A-01',
            'token' => Str::random(32),
        ]);
    }

    private function createStaff(Restaurant $restaurant, string $role): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    private function orderPayload(Table $table, Menu $menu): array
    {
        return [
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081234567890',
            'payment_method' => 'cash',
            'items' => [
                ['menu_id' => $menu->id, 'quantity' => 1],
            ],
        ];
    }

    public function test_admin_and_kitchen_can_toggle_menu_availability_and_only_that_field_changes(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $categoryA = $this->createCategory($restaurantA, 'Makanan');
        $categoryB = $this->createCategory($restaurantB, 'Makanan');
        $menuA = $this->createMenu($restaurantA, $categoryA, 'Nasi Goreng', true, 20000);
        $menuB = $this->createMenu($restaurantB, $categoryB, 'Menu B', true, 15000);

        $adminA = $this->createStaff($restaurantA, 'admin');
        $kitchenA = $this->createStaff($restaurantA, 'kitchen');
        $cashierA = $this->createStaff($restaurantA, 'cashier');
        $customer = User::factory()->create(['restaurant_id' => null]);
        $customer->assignRole('customer');

        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [
            'is_available' => false,
        ])->assertUnauthorized();

        Sanctum::actingAs($adminA);
        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [
            'is_available' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $menuA->id)
            ->assertJsonPath('data.is_available', false);

        $this->assertDatabaseHas('menus', [
            'id' => $menuA->id,
            'name' => 'Nasi Goreng',
            'price' => 20000,
            'category_id' => $categoryA->id,
            'is_available' => 0,
        ]);

        Sanctum::actingAs($kitchenA);
        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [
            'is_available' => true,
            'name' => 'Hacked',
            'price' => 1,
            'category_id' => $categoryB->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_available', true);

        $freshMenu = $menuA->fresh();
        $this->assertTrue($freshMenu->is_available);
        $this->assertSame('Nasi Goreng', $freshMenu->name);
        $this->assertSame(20000, $freshMenu->price);
        $this->assertSame($categoryA->id, $freshMenu->category_id);

        Sanctum::actingAs($cashierA);
        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [
            'is_available' => false,
        ])->assertForbidden();
        $this->assertTrue($menuA->fresh()->is_available);

        Sanctum::actingAs($customer);
        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [
            'is_available' => false,
        ])->assertForbidden();

        Sanctum::actingAs($adminA);
        $this->patchJson("/api/admin/menus/{$menuB->id}/availability", [
            'is_available' => false,
        ])->assertNotFound();
        $this->assertTrue($menuB->fresh()->is_available);

        $this->patchJson("/api/admin/menus/{$menuA->id}/availability", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_available');
    }

    public function test_kitchen_cannot_create_or_update_menus_and_categories(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $category = $this->createCategory($restaurant, 'Makanan');
        $menu = $this->createMenu($restaurant, $category, 'Nasi Goreng');
        $kitchen = $this->createStaff($restaurant, 'kitchen');

        Sanctum::actingAs($kitchen);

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
            'is_available' => false,
        ])->assertForbidden();

        $this->postJson('/api/admin/categories', [
            'name' => 'Snack',
            'is_active' => true,
        ])->assertForbidden();

        $this->putJson("/api/admin/categories/{$category->id}", [
            'name' => 'Hacked',
            'is_active' => false,
        ])->assertForbidden();

        $this->assertSame('Nasi Goreng', $menu->fresh()->name);
        $this->assertTrue($menu->fresh()->is_available);
        $this->assertSame('Makanan', $category->fresh()->name);
        $this->assertTrue((bool) $category->fresh()->is_active);
    }

    public function test_order_rejects_unavailable_menu_or_inactive_category_and_accepts_when_available_again(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $activeCategory = $this->createCategory($restaurant, 'Makanan');
        $inactiveCategory = $this->createCategory($restaurant, 'Minuman', false);

        $unavailableMenu = $this->createMenu($restaurant, $activeCategory, 'Menu Habis', false);
        $menuInInactiveCategory = $this->createMenu($restaurant, $inactiveCategory, 'Menu Kategori Tutup');
        $table = $this->createTable($restaurant);

        $unavailableResponse = $this->postJson(
            "/api/t/{$table->token}/orders",
            $this->orderPayload($table, $unavailableMenu)
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->assertStringContainsString('Menu Habis', $unavailableResponse->getContent());
        $this->assertDatabaseCount('orders', 0);

        $inactiveCategoryResponse = $this->postJson(
            "/api/t/{$table->token}/orders",
            $this->orderPayload($table, $menuInInactiveCategory)
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->assertStringContainsString('Menu Kategori Tutup', $inactiveCategoryResponse->getContent());
        $this->assertDatabaseCount('orders', 0);

        $unavailableMenu->update(['is_available' => true]);

        $this->postJson(
            "/api/t/{$table->token}/orders",
            $this->orderPayload($table, $unavailableMenu)
        )->assertCreated();

        $this->assertDatabaseCount('orders', 1);

        $inactiveCategory->update(['is_active' => true]);

        $this->postJson(
            "/api/t/{$table->token}/orders",
            $this->orderPayload($table, $menuInInactiveCategory)
        )->assertCreated();

        $this->assertDatabaseCount('orders', 2);
    }

    public function test_public_menu_and_category_endpoints_hide_inactive_categories_but_keep_out_of_stock_menu(): void
    {
        $restaurant = $this->createRestaurant('Restoran A');
        $activeCategory = $this->createCategory($restaurant, 'Makanan');
        $inactiveCategory = $this->createCategory($restaurant, 'Minuman', false);

        $availableMenu = $this->createMenu($restaurant, $activeCategory, 'Menu Tersedia', true);
        $outOfStockMenu = $this->createMenu($restaurant, $activeCategory, 'Menu Habis', false);
        $hiddenMenu = $this->createMenu($restaurant, $inactiveCategory, 'Menu Kategori Nonaktif', true);
        $table = $this->createTable($restaurant);

        $menuResponse = $this->getJson("/api/t/{$table->token}/menus")->assertOk();
        $menus = collect($menuResponse->json('data'));
        $menuIds = $menus->pluck('id')->all();

        $this->assertContains($availableMenu->id, $menuIds);
        $this->assertContains($outOfStockMenu->id, $menuIds);
        $this->assertNotContains($hiddenMenu->id, $menuIds);
        $this->assertSame(false, $menus->firstWhere('id', $outOfStockMenu->id)['is_available']);
        $this->assertSame(true, $menus->firstWhere('id', $availableMenu->id)['is_available']);

        $categoryResponse = $this->getJson("/api/t/{$table->token}/categories")->assertOk();
        $categoryIds = collect($categoryResponse->json('data'))->pluck('id')->all();

        $this->assertContains($activeCategory->id, $categoryIds);
        $this->assertNotContains($inactiveCategory->id, $categoryIds);
    }
}
