<?php

namespace App\Services;

use App\Models\Order;
use App\Support\CurrentRestaurant;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class PaymentService
{
    /**
     * Create a new class instance.
     */
    public function __construct(private readonly OrderService $orderService,)
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$isProduction = config('midtrans.is_production');
        Config::$clientKey = config('midtrans.client_key');
    }

    public function createPayment(Order $order): string
    {
        $order->load('items.menu');

        $params = [
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => (int) $order->total,

            ],
            'customer_details' => [
                'first_name' => $order->customer_name,
                'email' => $order->customer_email,
                'phone' => $order->customer_phone,
            ],
            'callbacks' => [
                'finish' => config('app.frontend_url') . '/payment-success',
            ],
            'items_details' => $order->items->map(function ($item) {
                return [
                    'id' => (string) $item->menu_id,
                    'name' => $item->menu->name,
                    'price' => (int) $item->price,
                    'quantity' => $item->quantity
                ];
            })->values()->toArray()
        ];

        return Snap::getSnapToken($params);
    }

    public function handleNotification(array $data): void
    {
        $orderNumber = (string) ($data['order_id'] ?? '');
        $statusCode = (string) ($data['status_code'] ?? '');
        $grossAmount = (string) ($data['gross_amount'] ?? '');
        $signatureKey = (string) ($data['signature_key'] ?? '');
        $serverKey = (string) config('midtrans.server_key');

        $expectedSignature = hash(
            'sha512',
            $orderNumber . $statusCode . $grossAmount . $serverKey
        );

        if ($serverKey === '' || $signatureKey === '' || ! hash_equals($expectedSignature, $signatureKey)) {
            Log::warning('Midtrans webhook rejected: invalid signature', [
                'order_id' => $orderNumber,
            ]);

            abort(403, 'Invalid signature.');
        }

        $transactionStatus = (string) ($data['transaction_status'] ?? '');
        $fraudStatus = isset($data['fraud_status']) ? (string) $data['fraud_status'] : null;

        $currentRestaurant = app(CurrentRestaurant::class);
        $currentRestaurant->set(null);

        try {
            $order = Order::withoutGlobalScopes()
                ->where('order_number', $orderNumber)
                ->first();

            if (! $order) {
                Log::warning('Midtrans webhook rejected: order not found', [
                    'order_id' => $orderNumber,
                ]);

                abort(404, 'Order not found.');
            }

            $expectedCents = (int) round((float) $order->total * 100);
            $receivedCents = (int) round((float) $grossAmount * 100);

            if ($expectedCents !== $receivedCents) {
                Log::warning('Midtrans webhook rejected: gross_amount mismatch', [
                    'order_id' => $orderNumber,
                    'expected' => (string) $order->total,
                    'received' => $grossAmount,
                ]);

                abort(422, 'Invalid gross amount.');
            }

            $currentRestaurant->set((int) $order->restaurant_id);

            if ($order->payment_status === 'paid') {
                return;
            }

            if ($transactionStatus === 'capture' && $fraudStatus === 'accept') {
                $this->orderService->markAsPaid($order, true);
                return;
            }

            if ($transactionStatus === 'settlement') {
                $this->orderService->markAsPaid($order, true);

                return;
            }

            if (
                in_array($transactionStatus, [
                    'cancel',
                    'deny',
                    'expire',
                ], true)
            ) {
                if ($order->status === 'pending') {
                    $order->update([
                        'status' => 'cancelled',
                    ]);
                }
            }
        } finally {
            $currentRestaurant->set(null);
        }
    }
}
