<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StorePlanRequest;
use App\Http\Requests\SuperAdmin\UpdatePlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use App\Services\PlanService;

class PlanController extends Controller
{
    public function __construct(private PlanService $planService) {}

    public function index()
    {
        return response()->json([
            'data' => PlanResource::collection($this->planService->getAll()),
        ]);
    }

    public function store(StorePlanRequest $request)
    {
        $plan = $this->planService->create($request->validated());

        return response()->json([
            'message' => 'Plan created successfully.',
            'data' => PlanResource::make($plan),
        ], 201);
    }

    public function show(Plan $plan)
    {
        return response()->json([
            'data' => PlanResource::make($plan),
        ]);
    }

    public function update(UpdatePlanRequest $request, Plan $plan)
    {
        $plan = $this->planService->update($plan, $request->validated());

        return response()->json([
            'message' => 'Plan updated successfully.',
            'data' => PlanResource::make($plan),
        ]);
    }
}
