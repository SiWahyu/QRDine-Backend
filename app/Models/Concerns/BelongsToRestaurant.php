<?php

namespace App\Models\Concerns;

use App\Models\Restaurant;
use App\Models\Scopes\RestaurantScope;
use App\Support\CurrentRestaurant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToRestaurant
{
    protected static function bootBelongsToRestaurant(): void
    {
        static::addGlobalScope(new RestaurantScope());

        static::creating(function ($model) {
            if (empty($model->restaurant_id)) {
                $restaurantId = app(CurrentRestaurant::class)->id();

                if ($restaurantId !== null) {
                    $model->restaurant_id = $restaurantId;
                }
            }
        });
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
