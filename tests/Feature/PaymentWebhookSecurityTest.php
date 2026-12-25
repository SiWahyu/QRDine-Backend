<?php

namespace Tests\Feature;

use App\Mail\OrderReceiptMail;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('midtrans.server_key', 'test-server-key');
    }

    private function createOrder(): Order
    {
        $restaurant = Restaurant::factory()->create([
            'name' => 'Restoran A',
            'tax_percentage' => 10,
            'service_charge' => 5,
        ]);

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

    private function payload(Order $order, array $overrides = []): array
    {
        $payload = array_merge([
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '23000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ], $overrides);

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id']
                . $payload['status_code']
                . $payload['gross_amount']
                . config('midtrans.server_key')
        );

        if (array_key_exists('signature_key', $overrides)) {
            $payload['signature_key'] = $overrides['signature_key'];
        }

        return $payload;
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $order = $this->createOrder();

        $this->postJson(
            '/api/payments/midtrans/notification',
            $this->payload($order, ['signature_key' => 'invalid-signature'])
        )->assertForbidden();

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->status);
    }

    public function test_webhook_rejects_gross_amount_mismatch(): void
    {
        $order = $this->createOrder();

        $payload = $this->payload($order, ['gross_amount' => '1000.00']);

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertStatus(422);

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->status);
    }

    public function test_valid_notification_marks_order_paid_and_duplicate_is_safe(): void
    {
        Mail::fake();

        $order = $this->createOrder();
        $payload = $this->payload($order);

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        Mail::assertSent(OrderReceiptMail::class, 1);

        $this->postJson(
            '/api/payments/midtrans/notification',
            $this->payload($order, [
                'transaction_status' => 'pending',
                'fraud_status' => 'accept',
            ])
        )->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        $this->postJson(
            '/api/payments/midtrans/notification',
            $this->payload($order, ['transaction_status' => 'expire'])
        )->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);

        Mail::assertSent(OrderReceiptMail::class, 1);
    }
}
