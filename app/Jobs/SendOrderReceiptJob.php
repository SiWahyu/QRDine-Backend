<?php

namespace App\Jobs;

use App\Mail\OrderReceiptMail;
use App\Models\Order;
use App\Support\CurrentRestaurant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendOrderReceiptJob implements ShouldQueue
{
    use Queueable;


    public function __construct(public int $orderId) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $order = Order::withoutGlobalScopes()->findOrFail($this->orderId);

        $currentRestaurant = app(CurrentRestaurant::class);
        $previousRestaurantId = $currentRestaurant->id();
        $currentRestaurant->set((int) $order->restaurant_id);

        try {
            $order->load([
                'table',
                'items.menu',
            ]);

            Mail::to($order->customer_email)
                ->send(new OrderReceiptMail($order));
        } finally {
            $currentRestaurant->set($previousRestaurantId);
        }
    }
}
