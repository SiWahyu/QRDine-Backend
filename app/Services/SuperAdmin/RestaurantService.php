<?php

namespace App\Services\SuperAdmin;

use App\DTOs\RestaurantUpdateData;
use App\Models\Restaurant;
use App\Models\Scopes\RestaurantScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class RestaurantService
{
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery()->latest('id');

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['search'])) {
            $query->where('name', 'like', '%'.trim((string) $filters['search']).'%');
        }

        return $query
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();
    }

    public function show(int $restaurantId): Restaurant
    {
        return $this->baseQuery()->findOrFail($restaurantId);
    }

    public function update(Restaurant $restaurant, RestaurantUpdateData $data): Restaurant
    {
        $restaurant->update($data->attributes);

        return $this->show($restaurant->id);
    }

    public function setActive(Restaurant $restaurant, bool $isActive): Restaurant
    {
        $restaurant->update(['is_active' => $isActive]);

        return $this->show($restaurant->id);
    }

    private function baseQuery(): Builder
    {
        return Restaurant::query()
            ->with(['owner:id,name,email', 'subscription.plan'])
            ->withCount([
                'tables' => fn (Builder $query) => $query->withoutGlobalScopes([RestaurantScope::class]),
                'menus' => fn (Builder $query) => $query->withoutGlobalScopes([RestaurantScope::class]),
                'orders' => fn (Builder $query) => $query->withoutGlobalScopes([RestaurantScope::class]),
                'users',
            ]);
    }
}
