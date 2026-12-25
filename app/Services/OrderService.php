<?php

namespace App\Services;

use App\DTOs\OrderData;
use App\Events\Order\OrderCreated;
use App\Events\OrderPaid;
use App\Events\OrderPaidPublic;
use App\Jobs\ExpireCashOrderJob;
use App\Jobs\SendOrderReceiptJob;
use App\Models\Table;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\CurrentRestaurant;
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

            $menus = Menu::with('category')
                ->whereIn('id', $menuIds)
                ->where('restaurant_id', $table->restaurant_id)
                ->get()
                ->keyBy('id');

            if ($menus->count() !== $menuIds->count()) {
                throw ValidationException::withMessages([
                    'items' => ['One or more menus do not belong to this restaurant.'],
                ]);
            }

            $unavailableMenu = $menus->first(
                fn (Menu $menu) => ! $menu->is_available
                    || ! $menu->category
                    || ! $menu->category->is_active
            );

            if ($unavailableMenu !== null) {
                throw ValidationException::withMessages([
                    'items' => ["Menu {$unavailableMenu->name} sedang tidak tersedia."],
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
                    'menu_name' => $menu->name,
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

            $currentRestaurant = app(CurrentRestaurant::class);
            $previousRestaurantId = $currentRestaurant->id();

            try {
                ExpireCashOrderJob::dispatch($order->id)->delay(now()->addMinutes(15));
            } finally {
                $currentRestaurant->set($previousRestaurantId);
            }
        }

        return $order;
    }

    private function generateOrderNumber(): string
    {
        return 'ORD-' .
            now()->format('YmdHis') .
            '-' .
            strtoupper(Str::random(10));
    }

    public function cancel(string $orderNumber): Order

    {
        logger()->debug('Cancel Order Lookup', [
            'order_number' => $orderNumber,
            'restaurant_id' => app(\App\Support\CurrentRestaurant::class)->id(),
        ]);
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $currentRestaurantId = app(CurrentRestaurant::class)->id();

        if ($currentRestaurantId === null || (int) $order->restaurant_id !== (int) $currentRestaurantId) {
            abort(404);
        }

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
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $currentRestaurantId = app(CurrentRestaurant::class)->id();

        if ($currentRestaurantId === null || (int) $order->restaurant_id !== (int) $currentRestaurantId) {
            abort(404);
        }

        return $order;
    }

    public function markAsPaid(Order $order, bool $gatewayVerified = false): Order
    {
        $changed = false;

        $paidOrder = DB::transaction(function () use ($order, $gatewayVerified, &$changed) {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedOrder->restaurant_id !== (int) $order->restaurant_id) {
                abort(404);
            }

            if ($gatewayVerified && $lockedOrder->payment_status === 'paid') {
                $lockedOrder->load(['items.menu']);

                return $lockedOrder;
            }

            if ($lockedOrder->status !== 'pending') {
                throw new UnprocessableEntityHttpException(
                    'Order cannot be paid.'
                );
            }

            if ($lockedOrder->payment_status !== 'pending') {
                throw new UnprocessableEntityHttpException(
                    'Order payment has already been processed.'
                );
            }

            if ($lockedOrder->payment_method === 'online' && ! $gatewayVerified) {
                throw new UnprocessableEntityHttpException(
                    'Online orders must be paid through the payment gateway.'
                );
            }

            $lockedOrder->update([
                'status' => 'confirmed',
                'payment_status' => 'paid',
            ]);

            $lockedOrder->load(['items.menu']);
            $changed = true;

            return $lockedOrder;
        });

        if (! $changed) {
            return $paidOrder;
        }

        $currentRestaurant = app(CurrentRestaurant::class);
        $previousRestaurantId = $currentRestaurant->id();

        try {
            SendOrderReceiptJob::dispatch($paidOrder->id);
        } finally {
            $currentRestaurant->set($previousRestaurantId);
        }

        broadcast(new OrderPaid(
            (int) $paidOrder->restaurant_id,
            $paidOrder->order_number
        ));

        broadcast(new OrderPaidPublic(
            $paidOrder->order_number,
            $paidOrder->payment_status,
            $paidOrder->status
        ));

        event(new OrderCreated($paidOrder));

        return $paidOrder;
    }
}