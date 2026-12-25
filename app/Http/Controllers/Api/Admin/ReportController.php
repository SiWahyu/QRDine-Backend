<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\SalesReportRequest;
use App\Http\Resources\Admin\SalesReportResource;
use App\Services\Admin\SalesReportService;

class ReportController extends Controller
{
    public function __construct(private SalesReportService $salesReportService) {}

    public function sales(SalesReportRequest $request)
    {
        $validated = $request->validated();
        $report = $this->salesReportService->generate($validated['from'], $validated['to']);

        return response()->json([
            'data' => SalesReportResource::make($report),
        ]);
    }
}
