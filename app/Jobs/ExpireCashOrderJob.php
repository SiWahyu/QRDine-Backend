<?php

namespace App\Jobs;

use App\Models\Order;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireCashOrderJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $currentRestaurant = app(CurrentRestaurant::class);
        $currentRestaurant->set(null);

        try {
            $order = Order::withoutGlobalScopes()->find($this->orderId);

            if (! $order) {
                return;
            }

            $currentRestaurant->set((int) $order->restaurant_id);

            if ($order->payment_status !== 'pending') {
                return;
            }

            $order->update([
                'status' => 'cancelled',
            ]);
        } finally {
            $currentRestaurant->set(null);
        }
    }
}
