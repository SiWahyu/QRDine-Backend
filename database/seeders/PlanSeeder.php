<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Support\PlanCatalog;
use Database\Seeders\Concerns\GuardsAgainstProduction;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    use GuardsAgainstProduction;

    public function run(): void
    {
        $this->ensureNotProduction();

        foreach (PlanCatalog::all() as $slug => $attributes) {
            Plan::query()->updateOrCreate(
                ['slug' => $slug],
                $attributes
            );
        }
    }
}
