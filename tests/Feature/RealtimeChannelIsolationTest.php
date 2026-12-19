<?php

namespace Tests\Feature;

use App\Events\Order\OrderCreated;
use App\Events\Order\OrderUpdate;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RealtimeChannelIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function createRestaurant(string $name): Restaurant
    {
        return Restaurant::create([
            'name' => $name,
            'tax_percentage' => 10,
            'service_charge' => 5,
        ]);
    }

    private function createOrder(Restaurant $restaurant): Order
    {
        $table = Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => 'A-01',
            'token' => Str::random(32),
        ]);

        return Order::create([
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
    }

    private function configurePusher(): void
    {
        config()->set('broadcasting.default', 'pusher');
        config()->set('broadcasting.connections.pusher.key', 'test-key');
        config()->set('broadcasting.connections.pusher.secret', 'test-secret');
        config()->set('broadcasting.connections.pusher.app_id', 'test-app');
    }

    public function test_order_events_use_private_restaurant_channels_without_cross_tenant_data(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $orderA = $this->createOrder($restaurantA);
        $orderB = $this->createOrder($restaurantB);

        $expectedChannel = "private-restaurant.{$restaurantA->id}.orders";

        $created = new OrderCreated($orderA);
        $createdChannels = $created->broadcastOn();
        $this->assertInstanceOf(PrivateChannel::class, $createdChannels[0]);
        $this->assertSame($expectedChannel, $createdChannels[0]->name);
        $this->assertStringNotContainsString($orderB->order_number, json_encode($created->broadcastWith()));

        $updated = new OrderUpdate($orderA);
        $updatedChannels = $updated->broadcastOn();
        $this->assertInstanceOf(PrivateChannel::class, $updatedChannels[0]);
        $this->assertSame($expectedChannel, $updatedChannels[0]->name);
        $this->assertStringNotContainsString($orderB->order_number, json_encode($updated->broadcastWith()));

        $paid = new OrderPaid($restaurantA->id, $orderA->order_number);
        $paidChannels = $paid->broadcastOn();
        $this->assertInstanceOf(PrivateChannel::class, $paidChannels[0]);
        $this->assertSame($expectedChannel, $paidChannels[0]->name);
        $this->assertStringNotContainsString($orderB->order_number, json_encode($paid->broadcastWith()));
    }

    public function test_channel_authorization_only_allows_same_restaurant_staff(): void
    {
        $this->configurePusher();
        require base_path('routes/channels.php');

        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $staffA = User::factory()->forRestaurant($restaurantA->id)->create();
        $superAdmin = User::factory()->create(['restaurant_id' => null]);

        $tokenA = $staffA->createToken('test')->plainTextToken;
        $superAdminToken = $superAdmin->createToken('test')->plainTextToken;

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-restaurant.{$restaurantB->id}.orders",
        ], ['Authorization' => "Bearer {$tokenA}"])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-restaurant.{$restaurantA->id}.orders",
        ], ['Authorization' => "Bearer {$superAdminToken}"])->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-restaurant.{$restaurantA->id}.orders",
        ], ['Authorization' => "Bearer {$tokenA}"])->assertOk();
    }
}
