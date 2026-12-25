<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\PlanCatalog;
use App\Support\SubscriptionBackfill;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RestaurantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CurrentRestaurant::class)->set(null);

        foreach (['super_admin', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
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

    public function test_superadmin_restaurant_creation_provisions_starter_trial(): void
    {
        $now = $this->freezeNow('2026-06-01 09:00:00');
        $superAdmin = User::factory()->create(['restaurant_id' => null]);
        $superAdmin->assignRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $this->postJson('/api/superadmin/restaurants', $this->restaurantPayload())
            ->assertCreated();

        $restaurant = Restaurant::query()->where('slug', 'warung-baru')->firstOrFail();
        $subscription = Subscription::query()
            ->with('plan')
            ->where('restaurant_id', $restaurant->id)
            ->firstOrFail();

        $this->assertSame('starter', $subscription->plan->slug);
        $this->assertSame('trial', $subscription->status);
        $this->assertSame(
            $now->addDays(14)->toDateTimeString(),
            $subscription->trial_ends_at?->toDateTimeString()
        );
        $this->assertNull($subscription->current_period_end);
        $this->assertSame('trial', $subscription->effectiveStatus());
        $this->assertSame(14, $subscription->daysRemaining());
    }

    public function test_self_signup_provisions_starter_trial_using_configured_days(): void
    {
        config()->set('tenancy.self_signup', true);
        config()->set('tenancy.trial_days', 7);

        $now = $this->freezeNow('2026-07-01 08:00:00');

        $this->postJson('/api/auth/register-restaurant', $this->restaurantPayload([
            'name' => 'Kedai Mandiri',
            'owner_email' => 'owner-mandiri@contoh.test',
        ]))->assertCreated();

        $restaurant = Restaurant::query()->where('slug', 'kedai-mandiri')->firstOrFail();
        $subscription = $restaurant->subscription()->with('plan')->firstOrFail();

        $this->assertSame('starter', $subscription->plan->slug);
        $this->assertSame('trial', $subscription->status);
        $this->assertSame(
            $now->addDays(7)->toDateTimeString(),
            $subscription->trial_ends_at?->toDateTimeString()
        );
        $this->assertSame('trial', $subscription->effectiveStatus());
    }

    public function test_subscription_backfill_provisions_pilot_only_when_missing(): void
    {
        $this->freezeNow('2026-06-05 10:00:00');

        $missing = Restaurant::factory()->create(['name' => 'Tanpa Langganan']);
        $missing->subscription()->delete();

        $existing = Restaurant::factory()->create(['name' => 'Langganan Kustom']);
        $starter = PlanCatalog::firstOrCreate('starter');
        $existing->subscription->update([
            'plan_id' => $starter->id,
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(5),
            'current_period_end' => null,
        ]);
        $existingTrialEnd = $existing->subscription->fresh()->trial_ends_at?->toDateTimeString();

        SubscriptionBackfill::run();
        SubscriptionBackfill::run();

        $pilot = Plan::query()->where('slug', 'pilot')->firstOrFail();
        $missingSubscription = Subscription::query()
            ->where('restaurant_id', $missing->id)
            ->firstOrFail();
        $existingSubscription = Subscription::query()
            ->where('restaurant_id', $existing->id)
            ->firstOrFail();

        $this->assertDatabaseCount('subscriptions', 2);
        $this->assertSame($pilot->id, $missingSubscription->plan_id);
        $this->assertSame('active', $missingSubscription->status);
        $this->assertNull($missingSubscription->trial_ends_at);
        $this->assertNull($missingSubscription->current_period_end);
        $this->assertSame($starter->id, $existingSubscription->plan_id);
        $this->assertSame('trial', $existingSubscription->status);
        $this->assertSame(
            $existingTrialEnd,
            $existingSubscription->trial_ends_at?->toDateTimeString()
        );

        $this->assertSame(0, $pilot->price_monthly);
        $this->assertFalse($pilot->is_public);
        $this->assertNull($pilot->max_tables);
        $this->assertNull($pilot->max_menus);
        $this->assertNull($pilot->max_users);
    }

    public function test_plan_and_restaurant_seeders_are_idempotent_and_seed_pilot_subscriptions(): void
    {
        $this->seed(PlanSeeder::class);
        $this->seed(PlanSeeder::class);

        $this->assertDatabaseCount('plans', 3);

        $starter = Plan::query()->where('slug', 'starter')->firstOrFail();
        $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
        $pilot = Plan::query()->where('slug', 'pilot')->firstOrFail();

        $this->assertSame(99000, $starter->price_monthly);
        $this->assertSame(5, $starter->max_tables);
        $this->assertSame(30, $starter->max_menus);
        $this->assertSame(3, $starter->max_users);
        $this->assertTrue($starter->is_public);

        $this->assertSame(249000, $pro->price_monthly);
        $this->assertSame(30, $pro->max_tables);
        $this->assertSame(150, $pro->max_menus);
        $this->assertSame(10, $pro->max_users);

        $this->assertSame(0, $pilot->price_monthly);
        $this->assertNull($pilot->max_tables);
        $this->assertNull($pilot->max_menus);
        $this->assertNull($pilot->max_users);
        $this->assertFalse($pilot->is_public);

        $this->seed(RestaurantSeeder::class);
        $this->seed(RestaurantSeeder::class);

        $restaurants = Restaurant::query()->whereIn('name', ['Warung Sejahtera', 'Kopi Senja'])->get();
        $this->assertCount(2, $restaurants);

        foreach ($restaurants as $restaurant) {
            $subscription = $restaurant->subscription()->with('plan')->firstOrFail();
            $this->assertSame('pilot', $subscription->plan->slug);
            $this->assertSame('active', $subscription->status);
            $this->assertNull($subscription->current_period_end);
        }

        $warung = $restaurants->firstWhere('name', 'Warung Sejahtera');
        $warung->subscription->update([
            'plan_id' => $starter->id,
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(10),
        ]);

        $this->seed(RestaurantSeeder::class);

        $warungSubscription = $warung->subscription()->with('plan')->firstOrFail();
        $this->assertSame('starter', $warungSubscription->plan->slug);
        $this->assertSame('trial', $warungSubscription->status);
    }
}
