<?php

namespace Tests\Feature;

use App\Events\Order\OrderCreated;
use App\Events\OrderPaid;
use App\Events\OrderPaidPublic;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderPaidBroadcastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    private function createOrder(Restaurant $restaurant, array $overrides = []): Order
    {
        $table = Table::create([
            'restaurant_id' => $restaurant->id,
            'number' => 'T-'.Str::random(6),
            'token' => Str::random(32),
        ]);

        return Order::create(array_merge([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'customer_name' => 'Rahasia Pelanggan',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '081298765432',
            'order_number' => 'ORD-'.Str::random(20),
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'status' => 'pending',
            'subtotal' => 20000,
            'tax_amount' => 2000,
            'service_amount' => 1000,
            'total' => 23000,
        ], $overrides));
    }

    private function fakeBroadcastEvents(): void
    {
        Event::fake([
            OrderPaid::class,
            OrderPaidPublic::class,
            OrderCreated::class,
        ]);
    }

    private function assertMinimalPublicPayload(OrderPaidPublic $event, Order $order): void
    {
        $payload = $event->broadcastWith();

        $this->assertSame([
            'order_number' => $order->order_number,
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ], $payload);

        $encoded = json_encode($payload);

        $this->assertStringNotContainsString($order->customer_name, $encoded);
        $this->assertStringNotContainsString($order->customer_phone, $encoded);
        $this->assertStringNotContainsString((string) $order->total, $encoded);
        $this->assertArrayNotHasKey('customer_name', $payload);
        $this->assertArrayNotHasKey('customer_phone', $payload);
        $this->assertArrayNotHasKey('total', $payload);
        $this->assertArrayNotHasKey('restaurant_id', $payload);
        $this->assertArrayNotHasKey('items', $payload);
        $this->assertArrayNotHasKey('id', $payload);
    }

    private function assertPublicChannel(OrderPaidPublic $event, Order $order): void
    {
        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(Channel::class, $channels[0]);
        $this->assertNotInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame("order.{$order->order_number}", $channels[0]->name);
        $this->assertSame('order-paid', $event->broadcastAs());
    }

    private function assertStaffEventUnchanged(Order $order): void
    {
        Event::assertDispatched(OrderPaid::class, function (OrderPaid $event) use ($order) {
            $channels = $event->broadcastOn();

            return $event->orderNumber === $order->order_number
                && $event->restaurantId === $order->restaurant_id
                && count($channels) === 1
                && $channels[0] instanceof PrivateChannel
                && $channels[0]->name === "private-restaurant.{$order->restaurant_id}.orders"
                && $event->broadcastAs() === 'order-paid'
                && $event->broadcastWith() === [
                    'orderNumber' => $order->order_number,
                    'restaurant_id' => $order->restaurant_id,
                ];
        });
    }

    public function test_cashier_checkout_broadcasts_public_order_paid_channel_with_minimal_payload(): void
    {
        Mail::fake();
        $this->fakeBroadcastEvents();

        $restaurant = $this->createRestaurant('Restoran A');
        $order = $this->createOrder($restaurant, ['payment_method' => 'cash']);

        $cashier = User::factory()->forRestaurant($restaurant->id)->create();
        $cashier->assignRole('cashier');
        Sanctum::actingAs($cashier);

        $this->patchJson("/api/cashier/orders/{$order->order_number}/checkout")
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        Event::assertDispatched(OrderPaidPublic::class, function (OrderPaidPublic $event) use ($order) {
            $this->assertPublicChannel($event, $order);
            $this->assertMinimalPublicPayload($event, $order);

            return $event->orderNumber === $order->order_number;
        });

        $this->assertStaffEventUnchanged($order);
    }

    public function test_midtrans_webhook_broadcasts_public_order_paid_channel_with_minimal_payload(): void
    {
        Mail::fake();
        config()->set('midtrans.server_key', 'test-server-key');
        $this->fakeBroadcastEvents();

        $restaurant = $this->createRestaurant('Restoran A');
        $order = $this->createOrder($restaurant, [
            'payment_method' => 'online',
            'order_number' => 'ORD-WEBHOOK-1234567890',
        ]);

        $payload = [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '23000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id']
                .$payload['status_code']
                .$payload['gross_amount']
                .config('midtrans.server_key')
        );

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        Event::assertDispatched(OrderPaidPublic::class, function (OrderPaidPublic $event) use ($order) {
            $this->assertPublicChannel($event, $order);
            $this->assertMinimalPublicPayload($event, $order);

            return $event->orderNumber === $order->order_number;
        });

        $this->assertStaffEventUnchanged($order);
    }

    public function test_order_paid_public_event_uses_own_order_channel_and_no_cross_tenant_data(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $orderA = $this->createOrder($restaurantA);
        $orderB = $this->createOrder($restaurantB);

        $eventA = new OrderPaidPublic($orderA->order_number, 'paid', 'confirmed');
        $eventB = new OrderPaidPublic($orderB->order_number, 'paid', 'confirmed');

        $this->assertPublicChannel($eventA, $orderA);
        $this->assertPublicChannel($eventB, $orderB);
        $this->assertNotSame($eventA->broadcastOn()[0]->name, $eventB->broadcastOn()[0]->name);
        $this->assertStringNotContainsString($orderB->order_number, json_encode($eventA->broadcastWith()));
        $this->assertStringNotContainsString($orderA->order_number, json_encode($eventB->broadcastWith()));
        $this->assertStringNotContainsString($orderB->order_number, $eventA->broadcastOn()[0]->name);
    }

    public function test_webhook_only_broadcasts_public_event_for_the_paid_order(): void
    {
        Mail::fake();
        config()->set('midtrans.server_key', 'test-server-key');
        $this->fakeBroadcastEvents();

        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');

        $orderA = $this->createOrder($restaurantA, [
            'payment_method' => 'online',
            'order_number' => 'ORD-ONLINE-A-1234567890',
        ]);
        $orderB = $this->createOrder($restaurantB, [
            'payment_method' => 'online',
            'order_number' => 'ORD-ONLINE-B-1234567890',
        ]);

        $payload = [
            'order_id' => $orderA->order_number,
            'status_code' => '200',
            'gross_amount' => '23000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id']
                .$payload['status_code']
                .$payload['gross_amount']
                .config('midtrans.server_key')
        );

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertOk();

        Event::assertDispatched(OrderPaidPublic::class, function (OrderPaidPublic $event) use ($orderA) {
            return $event->orderNumber === $orderA->order_number
                && $event->broadcastOn()[0]->name === "order.{$orderA->order_number}";
        });

        Event::assertNotDispatched(OrderPaidPublic::class, function (OrderPaidPublic $event) use ($orderB) {
            return $event->orderNumber === $orderB->order_number
                || $event->broadcastOn()[0]->name === "order.{$orderB->order_number}";
        });

        $this->assertSame('pending', $orderB->fresh()->payment_status);
        $this->assertSame('pending', $orderB->fresh()->status);
    }
}
