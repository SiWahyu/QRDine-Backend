<?php

namespace App\Services;

use App\DTOs\OrderData;
use App\Events\Order\OrderCreated;
use App\Events\OrderPaid;
use App\Jobs\ExpireCashOrderJob;
use App\Jobs\SendOrderReceiptJob;
use App\Models\Table;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use function Illuminate\Support\now;

class OrderService
{
    public function store(OrderData $data): Order
    {

        $order = DB::transaction(function () use ($data) {
            $table = Table::with('restaurant')
                ->findOrFail($data->tableId);

            $menuIds = collect($data->items)
                ->pluck('menu_id')
                ->unique();

            $menus = Menu::whereIn('id', $menuIds)
                ->where('restaurant_id', $table->restaurant_id)
                ->get()
                ->keyBy('id');

            if ($menus->count() !== $menuIds->count()) {
                throw ValidationException::withMessages([
                    'items' => ['One or more menus do not belong to this restaurant.'],
                ]);
            }

            $subtotal = 0;


            foreach ($data->items as $item) {

                $menu = $menus[$item['menu_id']];

                $subtotal += $menu->price * $item['quantity'];
            }

            $taxAmount = ($subtotal * $table->restaurant->tax_percentage) / 100;

            $serviceAmount = ($subtotal * $table->restaurant->service_charge) / 100;

            $total = $subtotal + $taxAmount + $serviceAmount;

            $order = Order::create([
                'restaurant_id' => $table->restaurant_id,
                'user_id' => auth()->id(),
                'table_id' => $table->id,
                'customer_name' => $data->customerName,
                'customer_email' => $data->customerEmail,
                'customer_phone' => $data->customerPhone,
                'order_number' => $this->generateOrderNumber(),
                'payment_method' => $data->paymentMethod,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'service_amount' => $serviceAmount,
                'total' => $total,
            ]);

            $orderItems = [];

            foreach ($data->items as $item) {
                $menu = $menus[$item['menu_id']];

                $orderItems[] = [
                    'order_id' => $order->id,
                    'menu_id' => $menu->id,
                    'quantity' => $item['quantity'],
                    'price' => $menu->price,
                    'subtotal' => $menu->price * $item['quantity'],
                    'note' => $item['note'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            OrderItem::insert($orderItems);

            return $order->fresh()->load([
                'table',
                'items.menu',
            ]);
        });

        if ($order->payment_method === 'cash') {
            $expiredAt = now()->addMinutes(15);

            $order->update([
                'payment_expired_at' => $expiredAt,
            ]);

            ExpireCashOrderJob::dispatch($order)->delay(now()->addMinutes(15));
        }

        return $order;
    }

    private function generateOrderNumber(): string
    {
        return 'ORD-' .
            now()->format('YmdHis') .
            '-' .
            strtoupper(Str::random(4));
    }

    public function cancel(string $orderNumber): Order

    {
        logger()->debug('Cancel Order Lookup', [
            'order_number' => $orderNumber,
            'restaurant_id' => app(\App\Support\CurrentRestaurant::class)->id(),
        ]);
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if ($order->status !== 'pending' || $order->payment_status !== 'pending') {
            throw new UnprocessableEntityHttpException(
                'Order cannot be cancelled.'
            );
        }

        $order->update([
            'status' => 'cancelled',
        ]);

        return $order->fresh()->load([
            'table',
            'items.menu',
        ]);
    }

    public function pay(Order $order): Order
    {
        return $this->markAsPaid($order);
    }

    public function show(string $orderNumber): Order
    {
        return Order::where('order_number', $orderNumber)->firstOrFail();
    }

    public function markAsPaid(Order $order): Order
    {
        if ($order->status !== 'pending') {
            throw new UnprocessableEntityHttpException(
                'Order cannot be paid.'
            );
        }

        if ($order->payment_status !== 'pending') {
            throw new UnprocessableEntityHttpException(
                'Order payment has already been processed.'
            );
        }

        $order->update([
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        SendOrderReceiptJob::dispatch($order->id);

        broadcast(new OrderPaid(
            $order->order_number
        ));
        event(new OrderCreated($order));

        return $order->fresh();
    }
}