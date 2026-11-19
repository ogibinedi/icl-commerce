<?php

namespace App\Http\Controllers\Api\V1\Webhook;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\PaymentService;
use App\Support\IpShield;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly IpShield $ipShield,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $ip = trim((string) ($request->ip() ?? ''));

        if ($ip !== '' && ! $this->ipShield->isAllowedMidtransWebhookIp($ip)) {
            $this->ipShield->recordStrike($ip, 'midtrans_webhook_unauthorized_ip', 10);
            Log::warning('Midtrans webhook rejected from unauthorized source IP.', [
                'ip' => $ip,
            ]);

            abort(403, 'Sumber IP webhook Midtrans tidak diizinkan.');
        }

        $validated = $request->validate([
            'order_id' => ['required', 'string', 'max:120'],
            'status_code' => ['required', 'max:20'],
            'gross_amount' => ['required', 'max:40'],
            'signature_key' => ['required', 'string', 'max:256'],
            'transaction_id' => ['required', 'string', 'max:120'],
            'transaction_status' => ['required', 'string', 'max:40'],
            'fraud_status' => ['nullable', 'string', 'max:40'],
            'payment_type' => ['nullable', 'string', 'max:60'],
            'settlement_time' => ['nullable', 'string', 'max:64'],
            'transaction_time' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'max:10'],
        ]);

        try {
            $result = $this->paymentService->handleMidtransWebhook($validated);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() === 403 && $ip !== '') {
                $this->ipShield->recordStrike($ip, 'invalid_webhook_signature', 5);
            }

            throw $e;
        }

        return ApiResponse::success(
            [
                'external_order_id' => $result['payment']->external_order_id,
                'payment_status' => $result['payment']->status->value,
                'duplicate' => $result['duplicate'],
                'late_settlement' => $result['late_settlement'],
            ],
            $result['duplicate']
                ? 'Notifikasi webhook duplikat diabaikan secara idempoten.'
                : 'Notifikasi webhook Midtrans berhasil diproses.',
        );
    }
}
