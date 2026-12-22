<?php

namespace App\DTOs;

use App\Http\Requests\Restaurant\UpdateOwnRestaurantRequest;
use App\Http\Requests\SuperAdmin\UpdateRestaurantRequest;

class RestaurantUpdateData
{
    public function __construct(public array $attributes) {}

    public static function fromRequest(UpdateRestaurantRequest|UpdateOwnRestaurantRequest $request): self
    {
        return new self($request->validated());
    }
}
