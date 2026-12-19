<?php

namespace App\Services\Kitchen;

use App\Events\Order\OrderCreated;
use App\Events\Order\OrderUpdate;
use App\Models\Order;
use App\Support\CurrentRestaurant;

class OrderService
{
    public function getAll()
    {

        $order = Order::query()
            ->with(['table', 'items'])
            ->whereNotIn('status', ['pending', 'cancelled'])
            ->get();

        return $order;
    }

    public function updateStatus(Order $order, string $status)
    {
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

        $order->status = $status;
        $order->save();

        event(new OrderUpdate($order));
        return $order;
    }
}
