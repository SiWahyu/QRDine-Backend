<?php

namespace App\DTOs;

use App\Http\Requests\Table\StoreTableRequest;
use App\Http\Requests\Table\UpdateTableRequest;
use App\Support\CurrentRestaurant;

class TableData
{

    public function __construct(public readonly int $restaurantId, public readonly string $number) {}

    public static function fromRequest(StoreTableRequest|UpdateTableRequest $request): self
    {
        return new self(
            restaurantId: app(CurrentRestaurant::class)->id() ?? 0,
            number: $request->string('number')->toString()
        );
    }
}
