<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(public Order $order) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("restaurant.{$this->order->restaurant_id}.orders"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.created';
    }

    public function broadcastWith(): array
    {
        return [
            'order' => [
                'id' => $this->order->id,
                'restaurant_id' => $this->order->restaurant_id,
                'table_id' => $this->order->table_id,
                'order_number' => $this->order->order_number,
                'customer_name' => $this->order->customer_name,
                'payment_method' => $this->order->payment_method,
                'payment_status' => $this->order->payment_status,
                'status' => $this->order->status,
                'subtotal' => (float) $this->order->subtotal,
                'tax_amount' => (float) $this->order->tax_amount,
                'service_amount' => (float) $this->order->service_amount,
                'total' => (float) $this->order->total,
                'created_at' => $this->order->created_at?->toISOString(),
            ],
        ];
    }
}
