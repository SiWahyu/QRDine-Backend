<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\RecordSubscriptionPaymentRequest;
use App\Http\Requests\Subscription\UpdateSubscriptionRequest;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Models\Restaurant;
use App\Services\SubscriptionService;
use App\Support\RestaurantUsage;
use App\Support\SubscriptionSummary;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptionService) {}

    public function show(Request $request, Restaurant $restaurant)
    {
        return response()->json([
            'data' => $this->detailData($restaurant, $request),
        ]);
    }

    public function update(UpdateSubscriptionRequest $request, Restaurant $restaurant)
    {
        $this->subscriptionService->updateForRestaurant($restaurant, $request->validated());

        return response()->json([
            'message' => 'Subscription updated successfully.',
            'data' => $this->detailData($restaurant, $request),
        ]);
    }

    public function storePayment(RecordSubscriptionPaymentRequest $request, Restaurant $restaurant)
    {
        $this->subscriptionService->recordPayment(
            $restaurant,
            $request->validated(),
            $request->user()?->id
        );

        return response()->json([
            'message' => 'Subscription payment recorded successfully.',
            'data' => $this->detailData($restaurant, $request),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function detailData(Restaurant $restaurant, Request $request): array
    {
        $model = Restaurant::query()
            ->with([
                'subscription.plan',
                'subscription.payments' => fn ($query) => $query
                    ->with('recordedBy:id,name')
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id'),
            ])
            ->findOrFail($restaurant->id);
        $subscription = $model->subscription;

        $data = SubscriptionSummary::for(
            $subscription,
            RestaurantUsage::forRestaurantId($model->id)
        );

        $data['restaurant'] = [
            'id' => $model->id,
            'name' => $model->name,
            'slug' => $model->slug,
            'is_active' => (bool) $model->is_active,
        ];

        $data['payments'] = $subscription === null
            ? []
            : SubscriptionPaymentResource::collection($subscription->payments)->resolve($request);

        return $data;
    }
}
