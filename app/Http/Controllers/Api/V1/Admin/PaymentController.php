<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && $rawStatus !== ''
            ? PaymentStatus::tryFrom(strtolower(trim($rawStatus)))
            : null;

        $rawProvider = $request->query('provider');
        $provider = is_string($rawProvider) && $rawProvider !== ''
            ? PaymentProvider::tryFrom(strtolower(trim($rawProvider)))
            : null;

        $needsReview = $request->has('needs_review')
            ? $request->boolean('needs_review')
            : null;

        $perPage = (int) $request->integer('per_page', 15);

        $payments = $this->paymentService->listAdminPayments($status, $provider, $needsReview, $perPage);

        return ApiResponse::paginated(PaymentResource::collection($payments));
    }
}
