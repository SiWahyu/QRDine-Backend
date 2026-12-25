<?php

namespace App\Http\Resources;

use App\Support\SubscriptionSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return SubscriptionSummary::plan($this->resource) ?? [];
    }
}
