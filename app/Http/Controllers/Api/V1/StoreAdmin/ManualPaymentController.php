<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\VerifyManualPaymentRequest;
use App\Http\Resources\V1\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Services\PaymentService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManualPaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $store = StoreContext::fromRequest($request);
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && $rawStatus !== ''
            ? PaymentStatus::tryFrom(strtolower(trim($rawStatus)))
            : null;
        $needsReview = $request->has('needs_review')
            ? $request->boolean('needs_review')
            : null;
        $perPage = (int) $request->integer('per_page', 15);

        $payments = $this->paymentService->listStoreManualPayments($store->id, $status, $perPage, $needsReview);

        return ApiResponse::paginated(PaymentResource::collection($payments));
    }

    public function indexAll(Request $request): JsonResponse
    {
        $store = StoreContext::fromRequest($request);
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

        $payments = $this->paymentService->listStorePayments($store->id, $status, $provider, $needsReview, $perPage);

        return ApiResponse::paginated(PaymentResource::collection($payments));
    }

    public function downloadProof(Request $request, string $store, int $paymentId): StreamedResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $proof = $this->paymentService->getPrivateProofForStore($storeContext->id, $paymentId);

        return Storage::disk($proof['disk'])->response($proof['path'], $proof['download_name'], [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function verify(VerifyManualPaymentRequest $request, string $store, int $paymentId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $payment = $this->paymentService->verifyManualPayment(
            storeId: $storeContext->id,
            paymentId: $paymentId,
            decision: (string) $data['decision'],
            admin: $request->user(),
            note: $data['note'] ?? null,
        );

        return ApiResponse::success(
            new PaymentResource($payment),
            $data['decision'] === 'approve'
                ? 'Transfer manual berhasil disetujui dan pesanan ditandai lunas.'
                : 'Transfer manual ditolak dan pesanan dikembalikan ke status menunggu pembayaran.',
        );
    }
}
