<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\DashboardAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analyticsService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $days = (int) $request->integer('days', 30);
        $granularity = is_string($request->query('granularity'))
            ? strtolower(trim((string) $request->query('granularity')))
            : 'daily';

        $analytics = $this->analyticsService->build(null, $days, $granularity);

        return ApiResponse::success($analytics);
    }
}
