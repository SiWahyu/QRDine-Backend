<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PlanLimitReachedException extends RuntimeException
{
    public const CODE = 'plan_limit_reached';

    public function __construct(
        public readonly int $limit,
        public readonly string $resourceLabel,
    ) {
        parent::__construct("Batas paket tercapai: maksimal {$limit} {$resourceLabel}.");
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => self::CODE,
        ], 422);
    }
}
