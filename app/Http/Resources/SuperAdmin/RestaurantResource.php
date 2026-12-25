<?php

namespace App\Http\Resources\SuperAdmin;

use App\Support\SubscriptionSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'logo' => $this->logo,
            'tax_percentage' => (float) $this->tax_percentage,
            'service_charge' => (float) $this->service_charge,
            'phone' => $this->phone,
            'address' => $this->address,
            'is_active' => (bool) $this->is_active,
            'timezone' => $this->timezone,
            'owner_id' => $this->owner_id,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
                'email' => $this->owner->email,
            ] : null),
            'tables_count' => $this->whenCounted('tables'),
            'menus_count' => $this->whenCounted('menus'),
            'users_count' => $this->whenCounted('users'),
            'orders_count' => $this->whenCounted('orders'),
            'subscription' => $this->whenLoaded('subscription', function () {
                return SubscriptionSummary::for($this->subscription, [
                    'tables' => (int) ($this->tables_count ?? 0),
                    'menus' => (int) ($this->menus_count ?? 0),
                    'users' => (int) ($this->users_count ?? 0),
                ]);
            }),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
