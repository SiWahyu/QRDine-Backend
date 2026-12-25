<?php

namespace App\Services\Admin;

use App\DTOs\TableData;
use App\Models\Table;
use App\Services\PlanLimitService;

class TableService
{
    /**
     * Create a new class instance.
     */
    public function __construct(private readonly PlanLimitService $planLimitService) {}

    public function getAll()
    {

        return Table::query()
            ->latest()
            ->get([
                'id',
                'number',
                'token',
                'created_at'
            ]);
    }

    public function store(TableData $data): Table
    {
        $this->planLimitService->ensureCanCreate($data->restaurantId, 'tables');

        return Table::create([
            'restaurant_id' => $data->restaurantId,
            'number' => $data->number,
            'token' => Table::generateUniqueToken(),
        ]);
    }

    public function update(
        Table $table,
        TableData $data,
    ): bool {
        return $table->update([
            'number' => $data->number,
        ]);
    }

    public function regenerateToken(Table $table): Table
    {
        $table->update([
            'token' => Table::generateUniqueToken(),
        ]);

        return $table->fresh();
    }
}
