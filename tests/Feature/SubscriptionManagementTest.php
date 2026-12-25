<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Table;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\CurrentRestaurant;
use App\Support\PlanCatalog;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionManagementTest extends TestCase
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

    protected function tearDown(): void
    {
        SubscriptionPayment::flushEventListeners();
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function freezeNow(string $at): CarbonImmutable
    {
        $now = CarbonImmutable::parse($at);
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        return $now;
    }

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create(['restaurant_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function createStaff(Restaurant $restaurant, string $role = 'admin'): User
    {
        $user = User::factory()->forRestaurant($restaurant->id)->create();
        $user->assignRole($role);

        return $user;
    }

    private function assignPlan(Restaurant $restaurant, string $slug, array $overrides = []): Subscription
    {
        $plan = PlanCatalog::firstOrCreate($slug);
        $subscription = $restaurant->subscription;

        $subscription->update(array_merge([
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_end' => null,
        ], $overrides));

        return $subscription->fresh();
    }

    private function createTableRow(Restaurant $restaurant, string $number = 'A-01'): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => $number,
            'token' => Str::random(32),
        ]);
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

    private function createMenu(Restaurant $restaurant, Category $category): Menu
    {
        return Menu::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'slug' => 'nasi-goreng',
            'description' => 'Enak',
            'price' => 20000,
            'image' => 'menus/test.jpg',
            'is_available' => true,
        ]);
    }

    public function test_plan_endpoints_require_superadmin_and_crud_works_without_delete(): void
    {
        $adminRestaurant = Restaurant::factory()->create();
        $admin = $this->createStaff($adminRestaurant, 'admin');

        $this->getJson('/api/superadmin/plans')->assertUnauthorized();

        Sanctum::actingAs($admin);
        $this->getJson('/api/superadmin/plans')->assertForbidden();

        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $response = $this->postJson('/api/superadmin/plans', [
            'name' => 'Enterprise',
            'price_monthly' => 500000,
            'max_tables' => 100,
            'max_menus' => 500,
            'max_users' => 25,
            'is_public' => false,
            'is_active' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'enterprise')
            ->assertJsonPath('data.name', 'Enterprise')
            ->assertJsonPath('data.price_monthly', 500000)
            ->assertJsonPath('data.max_tables', 100)
            ->assertJsonPath('data.max_menus', 500)
            ->assertJsonPath('data.max_users', 25)
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.is_active', true);

        $planId = $response->json('data.id');
        $plan = Plan::query()->findOrFail($planId);

        $this->assertSame('enterprise', $plan->slug);

        $this->postJson('/api/superadmin/plans', [
            'name' => 'Duplikat',
            'slug' => 'enterprise',
            'price_monthly' => 1000,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        $this->postJson('/api/superadmin/plans', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price_monthly']);

        $this->getJson("/api/superadmin/plans/{$plan->id}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'enterprise');

        $plans = collect($this->getJson('/api/superadmin/plans')->assertOk()->json('data'));
        $this->assertTrue($plans->contains('slug', 'enterprise'));

        $this->patchJson("/api/superadmin/plans/{$plan->id}", [
            'name' => 'Enterprise Plus',
            'slug' => 'enterprise-plus',
            'price_monthly' => 600000,
            'max_tables' => null,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Enterprise Plus')
            ->assertJsonPath('data.slug', 'enterprise-plus')
            ->assertJsonPath('data.price_monthly', 600000)
            ->assertJsonPath('data.max_tables', null)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'name' => 'Enterprise Plus',
            'slug' => 'enterprise-plus',
            'price_monthly' => 600000,
            'max_tables' => null,
            'is_active' => 0,
        ]);

        $this->deleteJson("/api/superadmin/plans/{$plan->id}")->assertStatus(405);
        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_superadmin_can_show_and_update_subscription_details(): void
    {
        $this->freezeNow('2026-06-10 12:00:00');

        $restaurant = Restaurant::factory()->create(['name' => 'Restoran A']);
        $this->createStaff($restaurant, 'admin');
        $this->createTableRow($restaurant);
        $category = $this->createCategory($restaurant);
        $this->createMenu($restaurant, $category);

        $starter = PlanCatalog::firstOrCreate('starter');
        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $this->getJson("/api/superadmin/restaurants/{$restaurant->id}/subscription")
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'pilot')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', null)
            ->assertJsonPath('data.days_remaining', null)
            ->assertJsonPath('data.usage.tables', 1)
            ->assertJsonPath('data.usage.menus', 1)
            ->assertJsonPath('data.usage.users', 1)
            ->assertJsonPath('data.limits.max_tables', null)
            ->assertJsonPath('data.limits.max_menus', null)
            ->assertJsonPath('data.limits.max_users', null)
            ->assertJsonPath('data.restaurant.id', $restaurant->id)
            ->assertJsonPath('data.restaurant.name', 'Restoran A')
            ->assertJsonPath('data.restaurant.slug', $restaurant->slug)
            ->assertJsonPath('data.restaurant.is_active', true)
            ->assertJsonPath('data.payments', []);

        $periodEnd = CarbonImmutable::parse('2026-07-01T00:00:00Z');

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'plan_id' => $starter->id,
            'status' => 'active',
            'current_period_end' => $periodEnd->toISOString(),
            'notes' => 'Aktivasi manual',
        ])
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'starter')
            ->assertJsonPath('data.plan.price_monthly', 99000)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', $periodEnd->toISOString())
            ->assertJsonPath('data.limits.max_tables', 5)
            ->assertJsonPath('data.limits.max_menus', 30)
            ->assertJsonPath('data.limits.max_users', 3);

        $subscription = $restaurant->subscription()->firstOrFail();
        $this->assertSame($starter->id, $subscription->plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertSame($periodEnd->toISOString(), $subscription->current_period_end?->toISOString());
        $this->assertSame('Aktivasi manual', $subscription->notes);

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'status' => 'trial',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('trial_ends_at');

        $trialEnd = CarbonImmutable::parse('2026-06-20T00:00:00Z');

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'status' => 'trial',
            'trial_ends_at' => $trialEnd->toISOString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'trial')
            ->assertJsonPath('data.period_end', $trialEnd->toISOString());

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'status' => 'canceled',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'expired');
    }

    public function test_superadmin_can_restore_missing_subscription_via_update(): void
    {
        $this->freezeNow('2026-06-10 12:00:00');

        $restaurant = Restaurant::factory()->create();
        $restaurant->subscription()->delete();
        $starter = PlanCatalog::firstOrCreate('starter');
        Sanctum::actingAs($this->createSuperAdmin());

        $this->getJson("/api/superadmin/restaurants/{$restaurant->id}/subscription")
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.plan', null);

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'status' => 'active',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan_id');

        $periodEnd = CarbonImmutable::parse('2026-08-01T00:00:00Z');

        $this->putJson("/api/superadmin/restaurants/{$restaurant->id}/subscription", [
            'plan_id' => $starter->id,
            'status' => 'active',
            'current_period_end' => $periodEnd->toISOString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'starter')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', $periodEnd->toISOString());

        $this->assertDatabaseHas('subscriptions', [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $starter->id,
            'status' => 'active',
        ]);
    }

    public function test_manual_payment_extends_from_future_period_end_with_calendar_months(): void
    {
        $this->freezeNow('2026-01-15 10:00:00');

        $restaurant = Restaurant::factory()->create();
        $this->assignPlan($restaurant, 'starter', [
            'current_period_end' => CarbonImmutable::parse('2026-01-31 10:00:00'),
        ]);

        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $expectedPeriodEnd = CarbonImmutable::parse('2026-02-28 10:00:00')->toISOString();
        $expectedPaidAt = CarbonImmutable::parse('2026-01-15T09:00:00Z')->toISOString();

        $response = $this->postJson(
            "/api/superadmin/restaurants/{$restaurant->id}/subscription/payments",
            [
                'amount' => 149000,
                'months' => 1,
                'method' => 'transfer',
                'reference' => 'TRX-001',
                'notes' => 'Perpanjangan manual',
                'paid_at' => '2026-01-15T09:00:00Z',
            ]
        )
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', $expectedPeriodEnd)
            ->assertJsonPath('data.plan.slug', 'starter')
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', 149000)
            ->assertJsonPath('data.payments.0.months', 1)
            ->assertJsonPath('data.payments.0.method', 'transfer')
            ->assertJsonPath('data.payments.0.reference', 'TRX-001')
            ->assertJsonPath('data.payments.0.notes', 'Perpanjangan manual')
            ->assertJsonPath('data.payments.0.paid_at', $expectedPaidAt)
            ->assertJsonPath('data.payments.0.recorded_by.id', $superAdmin->id)
            ->assertJsonPath('data.payments.0.recorded_by.name', $superAdmin->name);

        $subscription = $restaurant->subscription()->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(
            $expectedPeriodEnd,
            $subscription->current_period_end?->toISOString()
        );

        $payment = SubscriptionPayment::query()->firstOrFail();
        $this->assertSame(149000, $payment->amount);
        $this->assertSame(1, $payment->months);
        $this->assertSame('transfer', $payment->method);
        $this->assertSame('TRX-001', $payment->reference);
        $this->assertSame($superAdmin->id, $payment->recorded_by);
        $this->assertSame($expectedPaidAt, $payment->paid_at?->toISOString());

        $response->assertJsonPath('data.usage.tables', 0);
    }

    public function test_manual_payment_uses_now_for_expired_and_trial_end_for_future_trial(): void
    {
        $this->freezeNow('2026-03-10 08:00:00');

        $expiredRestaurant = Restaurant::factory()->create();
        $this->assignPlan($expiredRestaurant, 'starter', [
            'current_period_end' => CarbonImmutable::parse('2026-02-01 08:00:00'),
        ]);

        $trialRestaurant = Restaurant::factory()->create();
        $this->assignPlan($trialRestaurant, 'starter', [
            'status' => 'trial',
            'trial_ends_at' => CarbonImmutable::parse('2026-03-20 08:00:00'),
            'current_period_end' => null,
        ]);

        $missingRestaurant = Restaurant::factory()->create();
        $missingRestaurant->subscription()->delete();

        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $expiredPeriodEnd = CarbonImmutable::parse('2026-04-10 08:00:00')->toISOString();
        $paidAtNow = CarbonImmutable::parse('2026-03-10 08:00:00')->toISOString();
        $trialPeriodEnd = CarbonImmutable::parse('2026-05-20 08:00:00')->toISOString();

        $this->postJson(
            "/api/superadmin/restaurants/{$expiredRestaurant->id}/subscription/payments",
            [
                'amount' => 99000,
                'months' => 1,
                'method' => 'cash',
            ]
        )
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', $expiredPeriodEnd)
            ->assertJsonPath('data.payments.0.paid_at', $paidAtNow);

        $this->postJson(
            "/api/superadmin/restaurants/{$trialRestaurant->id}/subscription/payments",
            [
                'amount' => 198000,
                'months' => 2,
                'method' => 'cash',
            ]
        )
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period_end', $trialPeriodEnd);

        $this->postJson(
            "/api/superadmin/restaurants/{$missingRestaurant->id}/subscription/payments",
            [
                'amount' => 99000,
                'months' => 1,
                'method' => 'cash',
            ]
        )->assertNotFound();

        $this->assertDatabaseCount('subscription_payments', 2);
    }

    public function test_payment_recording_rolls_back_subscription_when_payment_insert_fails(): void
    {
        $this->freezeNow('2026-03-10 08:00:00');

        $restaurant = Restaurant::factory()->create();
        $originalEnd = CarbonImmutable::parse('2026-04-01 00:00:00');
        $this->assignPlan($restaurant, 'starter', [
            'current_period_end' => $originalEnd,
        ]);

        SubscriptionPayment::creating(function () {
            throw new RuntimeException('Simulated payment failure');
        });

        try {
            app(SubscriptionService::class)->recordPayment($restaurant, [
                'amount' => 99000,
                'months' => 1,
                'method' => 'cash',
            ], null);

            $this->fail('Expected payment recording to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated payment failure', $exception->getMessage());
        } finally {
            SubscriptionPayment::flushEventListeners();
        }

        $subscription = $restaurant->subscription()->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(
            $originalEnd->toISOString(),
            $subscription->current_period_end?->toISOString()
        );
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_admin_subscription_endpoint_is_admin_only_and_tenant_isolated(): void
    {
        $restaurantA = Restaurant::factory()->create(['name' => 'Restoran A']);
        $restaurantB = Restaurant::factory()->create(['name' => 'Restoran B']);
        $this->assignPlan($restaurantA, 'starter');

        $adminA = $this->createStaff($restaurantA, 'admin');
        $kitchenA = $this->createStaff($restaurantA, 'kitchen');
        $cashierA = $this->createStaff($restaurantA, 'cashier');
        $adminB = $this->createStaff($restaurantB, 'admin');
        $this->createTableRow($restaurantA, 'A-01');
        $this->createTableRow($restaurantB, 'B-01');

        $this->getJson('/api/admin/subscription')->assertUnauthorized();

        Sanctum::actingAs($kitchenA);
        $this->getJson('/api/admin/subscription')->assertForbidden();

        Sanctum::actingAs($cashierA);
        $this->getJson('/api/admin/subscription')->assertForbidden();

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/admin/subscription')->assertForbidden();

        Sanctum::actingAs($adminA);
        $response = $this->getJson('/api/admin/subscription')
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'starter')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.usage.tables', 1)
            ->assertJsonPath('data.usage.menus', 0)
            ->assertJsonPath('data.usage.users', 3)
            ->assertJsonPath('data.limits.max_tables', 5)
            ->assertJsonPath('data.limits.max_menus', 30)
            ->assertJsonPath('data.limits.max_users', 3);
        $response->assertJsonMissingPath('data.restaurant');
        $response->assertJsonMissingPath('data.payments');

        Sanctum::actingAs($adminB);
        $this->getJson('/api/admin/subscription')
            ->assertOk()
            ->assertJsonPath('data.plan.slug', 'pilot')
            ->assertJsonPath('data.usage.tables', 1)
            ->assertJsonPath('data.usage.users', 1)
            ->assertJsonPath('data.limits.max_tables', null);
    }

    public function test_superadmin_restaurant_list_includes_subscription_and_keeps_query_count_constant(): void
    {
        $restaurant = Restaurant::factory()->create();
        $this->createStaff($restaurant, 'admin');
        $this->createTableRow($restaurant);
        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);

        $this->getJson('/api/superadmin/restaurants')->assertOk();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $firstResponse = $this->getJson('/api/superadmin/restaurants')->assertOk();
        $queryCountWithOneRestaurant = count(DB::getQueryLog());
        DB::disableQueryLog();

        $firstResponse
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subscription.plan.slug', 'pilot')
            ->assertJsonPath('data.0.subscription.status', 'active')
            ->assertJsonPath('data.0.subscription.usage.tables', 1)
            ->assertJsonPath('data.0.subscription.usage.menus', 0)
            ->assertJsonPath('data.0.subscription.usage.users', 1);

        for ($index = 0; $index < 10; $index++) {
            Restaurant::factory()->create();
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/superadmin/restaurants')
            ->assertOk()
            ->assertJsonCount(11, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'subscription' => [
                            'plan',
                            'status',
                            'period_end',
                            'days_remaining',
                            'usage',
                            'limits',
                        ],
                    ],
                ],
            ]);
        $queryCountWithManyRestaurants = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($queryCountWithOneRestaurant, $queryCountWithManyRestaurants);
    }
}
