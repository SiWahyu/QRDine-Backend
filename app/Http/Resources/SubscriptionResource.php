<?php

namespace App\Http\Resources;

use App\Models\Subscription;
use App\Support\RestaurantUsage;
use App\Support\SubscriptionSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    /**
     * @param  array{tables: int, menus: int, users: int}|null  $usage
     */
    public function __construct(Subscription $resource, private readonly ?array $usage = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $usage = $this->usage ?? RestaurantUsage::forRestaurantId((int) $this->resource->restaurant_id);

        return SubscriptionSummary::for($this->resource, $usage);
    }
}
