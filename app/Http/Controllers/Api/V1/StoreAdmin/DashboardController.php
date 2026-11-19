<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Enums\StoreRole;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\DashboardAnalyticsService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analyticsService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $store = StoreContext::fromRequest($request);
        $role = StoreContext::roleFromRequest($request);
        $includePaymentAlerts = in_array($role, [StoreRole::OWNER, StoreRole::ADMIN], true);
        $days = (int) $request->integer('days', 30);
        $granularity = is_string($request->query('granularity'))
            ? strtolower(trim((string) $request->query('granularity')))
            : 'daily';

        $analytics = $this->analyticsService->build($store->id, $days, $granularity, $includePaymentAlerts);

        return ApiResponse::success($analytics);
    }
}
