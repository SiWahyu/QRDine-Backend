<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionStatusTest extends TestCase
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

    private function createTable(Restaurant $restaurant): Table
    {
        return Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => 'A-01',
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

    public function test_effective_status_handles_period_grace_and_canceled_boundaries(): void
    {
        $now = $this->freezeNow('2026-06-10 12:00:00');
        $restaurant = Restaurant::factory()->create();
        $subscription = $restaurant->subscription;

        $this->assertSame('active', $subscription->effectiveStatus());

        $subscription->update([
            'current_period_end' => $now,
        ]);
        $this->assertSame('active', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'current_period_end' => $now->subSecond(),
        ]);
        $this->assertSame('grace', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'current_period_end' => $now->subDays(3),
        ]);
        $this->assertSame('grace', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'current_period_end' => $now->subDays(3)->subSecond(),
        ]);
        $this->assertSame('expired', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'current_period_end' => $now->addMonth(),
            'status' => 'canceled',
        ]);
        $this->assertSame('expired', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'status' => 'active',
            'current_period_end' => null,
        ]);
        $this->assertSame('active', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'status' => 'trial',
            'trial_ends_at' => null,
        ]);
        $this->assertSame('trial', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'trial_ends_at' => $now->addDays(2),
        ]);
        $this->assertSame('trial', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'trial_ends_at' => $now->subDay(),
        ]);
        $this->assertSame('grace', $subscription->fresh()->effectiveStatus());

        $subscription->update([
            'trial_ends_at' => $now->subDays(4),
        ]);
        $this->assertSame('expired', $subscription->fresh()->effectiveStatus());
    }

    public function test_grace_requests_succeed_with_headers_across_staff_and_table_access(): void
    {
        $now = $this->freezeNow('2026-06-10 12:00:00');
        $restaurant = Restaurant::factory()->create();
        $periodEnd = $now->subDay();
        $restaurant->subscription->update([
            'current_period_end' => $periodEnd,
        ]);

        $admin = $this->createStaff($restaurant, 'admin');
        $table = $this->createTable($restaurant);
        $expectedEndsAt = $periodEnd->toISOString();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/categories')
            ->assertOk()
            ->assertHeader('X-Subscription-Status', 'grace')
            ->assertHeader('X-Subscription-Ends-At', $expectedEndsAt);

        $this->getJson('/api/admin/subscription')
            ->assertOk()
            ->assertJsonPath('data.status', 'grace')
            ->assertHeader('X-Subscription-Status', 'grace');

        $this->getJson('/api/me')
            ->assertOk()
            ->assertHeader('X-Subscription-Status', 'grace')
            ->assertHeader('X-Subscription-Ends-At', $expectedEndsAt);

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$table->token}/menus")
            ->assertOk()
            ->assertHeader('X-Subscription-Status', 'grace')
            ->assertHeader('X-Subscription-Ends-At', $expectedEndsAt);

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/tables/{$table->token}")
            ->assertOk()
            ->assertHeader('X-Subscription-Status', 'grace');

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertHeader('X-Subscription-Status', 'grace')
            ->assertHeader('X-Subscription-Ends-At', $expectedEndsAt);
    }

    public function test_expired_subscription_blocks_staff_me_table_but_not_webhook_or_superadmin(): void
    {
        $now = $this->freezeNow('2026-06-10 12:00:00');
        $restaurant = Restaurant::factory()->create();
        $restaurant->subscription->update([
            'current_period_end' => $now->subDays(10),
        ]);

        $admin = $this->createStaff($restaurant, 'admin');
        $table = $this->createTable($restaurant);
        $this->createCategory($restaurant);
        $order = $this->createOrder($restaurant, $table);

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/categories')
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired')
            ->assertJsonPath('message', 'Langganan restoran telah berakhir');

        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired')
            ->assertJsonPath('message', 'Langganan restoran telah berakhir');

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$table->token}/menus")
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');
        $this->getJson("/api/tables/{$table->token}")
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');

        $this->restaurantWebhookStillWorks($order);

        $superAdmin = $this->createSuperAdmin();
        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/superadmin/restaurants')->assertOk();
        $this->getJson("/api/superadmin/restaurants/{$restaurant->id}/subscription")
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.plan.slug', 'pilot');
    }

    public function test_trial_subscription_is_blocked_after_grace_period(): void
    {
        $now = $this->freezeNow('2026-06-10 12:00:00');
        $restaurant = Restaurant::factory()->create();
        $restaurant->subscription->update([
            'status' => 'trial',
            'trial_ends_at' => $now->subDays(4),
            'current_period_end' => null,
        ]);

        $admin = $this->createStaff($restaurant, 'admin');

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');
    }

    public function test_missing_subscription_is_fail_closed_and_factory_provisions_pilot(): void
    {
        $restaurant = Restaurant::factory()->create();

        $this->assertDatabaseHas('subscriptions', [
            'restaurant_id' => $restaurant->id,
            'status' => 'active',
        ]);
        $this->assertSame('pilot', $restaurant->subscription()->firstOrFail()->plan->slug);

        $restaurant->subscription()->delete();

        $admin = $this->createStaff($restaurant, 'admin');
        $table = $this->createTable($restaurant);

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/categories')
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');

        app(CurrentRestaurant::class)->set(null);
        $this->getJson("/api/t/{$table->token}/menus")
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_expired');

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson("/api/superadmin/restaurants/{$restaurant->id}/subscription")
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.plan', null)
            ->assertJsonPath('data.period_end', null)
            ->assertJsonPath('data.days_remaining', 0)
            ->assertJsonPath('data.payments', []);
    }

    private function restaurantWebhookStillWorks(Order $order): void
    {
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

        $updated = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertSame('paid', $updated->payment_status);
        $this->assertSame('confirmed', $updated->status);
    }
}
