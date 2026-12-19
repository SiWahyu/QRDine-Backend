<?php

namespace App\Jobs;

use App\Models\Order;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireCashOrderJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $order = Order::withoutGlobalScopes()->find($this->order->id);

        if (! $order) {
            return;
        }

        $currentRestaurant = app(CurrentRestaurant::class);
        $previousRestaurantId = $currentRestaurant->id();
        $currentRestaurant->set((int) $order->restaurant_id);

        try {
            if ($order->payment_status !== 'pending') {
                return;
            }

            $order->update([
                'status' => 'cancelled',
            ]);
        } finally {
            $currentRestaurant->set($previousRestaurantId);
        }
    }
}
