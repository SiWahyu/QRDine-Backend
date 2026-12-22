<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderPaidPublic implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $orderNumber,
        public string $paymentStatus,
        public string $status,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("order.{$this->orderNumber}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order-paid';
    }

    public function broadcastWith(): array
    {
        return [
            'order_number' => $this->orderNumber,
            'payment_status' => $this->paymentStatus,
            'status' => $this->status,
        ];
    }
}
