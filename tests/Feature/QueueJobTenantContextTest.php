<?php

namespace Tests\Feature;

use App\Jobs\ExpireCashOrderJob;
use App\Jobs\SendOrderReceiptJob;
use App\Mail\OrderReceiptMail;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Support\CurrentRestaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueueJobTenantContextTest extends TestCase
{
    use RefreshDatabase;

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
            'number' => 'T-' . Str::random(6),
            'token' => Str::random(32),
        ]);

        return Order::create(array_merge([
            'restaurant_id' => $restaurant->id,
            'table_id' => $table->id,
            'customer_name' => 'Customer',
            'customer_email' => 'customer-' . Str::random(6) . '@example.com',
            'customer_phone' => '081234567890',
            'order_number' => 'ORD-' . Str::random(20),
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'status' => 'pending',
            'subtotal' => 20000,
            'tax_amount' => 2000,
            'service_amount' => 1000,
            'total' => 23000,
        ], $overrides));
    }

    public function test_send_receipt_job_succeeds_for_orders_from_restaurants_a_and_b_without_active_tenant(): void
    {
        Mail::fake();

        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $orderA = $this->createOrder($restaurantA);
        $orderB = $this->createOrder($restaurantB);

        $currentRestaurant = app(CurrentRestaurant::class);

        foreach ([$orderA, $orderB] as $order) {
            $currentRestaurant->set(null);

            (new SendOrderReceiptJob($order->id))->handle();

            $this->assertNull($currentRestaurant->id());
            Mail::assertSent(OrderReceiptMail::class, function (OrderReceiptMail $mail) use ($order) {
                return $mail->order->id === $order->id
                    && $mail->hasTo($order->customer_email);
            });
        }

        Mail::assertSent(OrderReceiptMail::class, 2);
    }

    public function test_send_receipt_job_skips_order_without_customer_email_and_resets_tenant(): void
    {
        Mail::fake();

        $restaurant = $this->createRestaurant('Restoran A');
        $order = $this->createOrder($restaurant, ['customer_email' => null]);

        $currentRestaurant = app(CurrentRestaurant::class);
        $currentRestaurant->set(null);

        (new SendOrderReceiptJob($order->id))->handle();

        $this->assertNull($currentRestaurant->id());
        Mail::assertNothingSent();
    }

    public function test_expire_cash_job_succeeds_for_orders_from_restaurants_a_and_b_without_active_tenant(): void
    {
        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $orderA = $this->createOrder($restaurantA);
        $orderB = $this->createOrder($restaurantB);

        $currentRestaurant = app(CurrentRestaurant::class);

        foreach ([$orderA, $orderB] as $order) {
            $currentRestaurant->set(null);

            $job = unserialize(serialize(new ExpireCashOrderJob($order->id)));
            $job->handle();

            $this->assertNull($currentRestaurant->id());
            $this->assertSame('cancelled', $order->fresh()->status);
        }
    }

    public function test_jobs_restore_tenant_from_order_and_do_not_leak_context_afterwards(): void
    {
        Mail::fake();

        $restaurantA = $this->createRestaurant('Restoran A');
        $restaurantB = $this->createRestaurant('Restoran B');
        $orderA = $this->createOrder($restaurantA);
        $orderB = $this->createOrder($restaurantB);

        $currentRestaurant = app(CurrentRestaurant::class);
        $currentRestaurant->set(null);

        (new SendOrderReceiptJob($orderA->id))->handle();
        $this->assertNull($currentRestaurant->id());

        (new ExpireCashOrderJob($orderB->id))->handle();
        $this->assertNull($currentRestaurant->id());
        $this->assertSame('pending', $orderA->fresh()->status);
        $this->assertSame('cancelled', $orderB->fresh()->status);

        $currentRestaurant->set($restaurantB->id);
        $this->assertSame($restaurantB->id, $currentRestaurant->id());
    }
}
