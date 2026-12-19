<?php

namespace App\Services\Cashier;

use App\Models\Order;
use App\Services\OrderService;
use App\Support\CurrentRestaurant;

class CheckoutService
{

    public function __construct(private OrderService $orderService) {}

    public function show(string $order_number)
    {
        $order = Order::query()
            ->select([
                'id',
                'restaurant_id',
                'order_number',
                'customer_name',
                'payment_method',
                'payment_status',
                'subtotal',
                'tax_amount',
                'service_amount',
                'total',
                'status',
                'created_at',
            ])
            ->with([
                'items:id,order_id,menu_id,quantity,price',
                'items.menu:id,name,price',
            ])
            ->where('order_number', $order_number)
            ->firstOrFail();

        $currentRestaurantId = app(CurrentRestaurant::class)->id();
        $userRestaurantId = auth()->user()?->restaurant_id;

        if (
            $currentRestaurantId === null
            || $userRestaurantId === null
            || (int) $userRestaurantId !== (int) $currentRestaurantId
            || (int) $order->restaurant_id !== (int) $currentRestaurantId
        ) {
            abort(404);
        }

        return $order;
    }

    public function checkout(string $order_number)
    {
        $order = $this->orderService->markAsPaid($this->show($order_number));

        return $order;
    }
}
