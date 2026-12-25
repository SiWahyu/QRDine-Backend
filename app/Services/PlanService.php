<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Support\Str;

class PlanService
{
    public function getAll()
    {
        return Plan::query()->orderBy('id')->get();
    }

    public function create(array $data): Plan
    {
        if (empty($data['slug'])) {
            $data['slug'] = $this->uniqueSlug($data['name']);
        }

        $data = array_merge([
            'is_public' => true,
            'is_active' => true,
        ], $data);

        return Plan::create($data)->fresh();
    }

    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($data);

        return $plan->fresh();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'plan';
        }

        $slug = $base;
        $suffix = 1;

        while (Plan::query()->where('slug', $slug)->exists()) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
