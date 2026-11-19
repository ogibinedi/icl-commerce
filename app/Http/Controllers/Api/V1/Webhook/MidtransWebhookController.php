<?php

namespace App\Http\Controllers\Api\V1\Webhook;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $result = $this->paymentService->handleMidtransWebhook($request->all());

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
