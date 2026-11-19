<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Payment\InitiateManualPaymentRequest;
use App\Http\Requests\Api\V1\Payment\InitiateMidtransPaymentRequest;
use App\Http\Requests\Api\V1\Payment\UploadManualProofRequest;
use App\Http\Resources\V1\CheckoutResource;
use App\Http\Resources\V1\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Services\PaymentService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function initiateMidtrans(InitiateMidtransPaymentRequest $request, string $code): JsonResponse
    {
        $payment = $this->paymentService->initiateMidtransPayment(
            checkoutCode: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $this->resolveGuestAccessToken($request),
            forceRetry: (bool) $request->boolean('retry'),
        );

        return ApiResponse::success(
            [
                'payment' => (new PaymentResource($payment))->resolve($request),
                'client_key' => (string) config('services.midtrans.client_key', ''),
                'is_production' => (bool) config('services.midtrans.is_production', false),
            ],
            'Sesi pembayaran Midtrans Snap berhasil disiapkan.',
        );
    }

    public function initiateManual(InitiateManualPaymentRequest $request, string $code): JsonResponse
    {
        $data = $request->validated();

        $result = $this->paymentService->initiateManualTransfer(
            checkoutCode: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $this->resolveGuestAccessToken($request),
            bankCode: $data['bank_code'] ?? null,
        );

        return ApiResponse::success(
            [
                'payment' => (new PaymentResource($result['payment']))->resolve($request),
                'bank_accounts' => $result['bank_accounts'],
            ],
            'Instruksi transfer bank manual siap digunakan.',
        );
    }

    public function uploadManualProof(UploadManualProofRequest $request, string $code): JsonResponse
    {
        $data = $request->validated();

        $result = $this->paymentService->uploadManualProof(
            checkoutCode: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $this->resolveGuestAccessToken($request),
            proofFile: $request->file('proof'),
            metadata: [
                'bank_name' => $data['bank_name'] ?? null,
                'sender_name' => $data['sender_name'] ?? null,
                'transfer_note' => $data['transfer_note'] ?? null,
            ],
        );

        return ApiResponse::success(
            [
                'payment' => (new PaymentResource($result['payment']))->resolve($request),
                'checkout' => (new CheckoutResource($result['checkout']))->resolve($request),
            ],
            'Bukti transfer berhasil diunggah dan sedang menunggu verifikasi admin.',
        );
    }

    private function resolveGuestAccessToken(Request $request): ?string
    {
        $headerToken = $request->header('X-Guest-Access-Token');
        if (is_string($headerToken) && trim($headerToken) !== '') {
            return trim($headerToken);
        }

        $queryToken = $request->query('access_token');

        return is_string($queryToken) && trim($queryToken) !== '' ? trim($queryToken) : null;
    }
}
