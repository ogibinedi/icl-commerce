<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Jobs\ReleaseExpiredReservationsJob;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
use App\Services\PaymentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$raw = $argv[1] ?? '';
$job = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

if (isset($job['start_at']) && is_numeric($job['start_at'])) {
    $target = (float) $job['start_at'];
    while (microtime(true) < $target) {
        usleep(2000);
    }
}

try {
    $action = (string) ($job['action'] ?? '');

    if ($action === 'checkout') {
        $user = isset($job['user_id']) && $job['user_id'] !== null
            ? User::query()->findOrFail((int) $job['user_id'])
            : null;

        /** @var CheckoutService $service */
        $service = $app->make(CheckoutService::class);
        $result = $service->checkout(
            user: $user,
            guestTokenHash: isset($job['guest_token_hash']) ? (string) $job['guest_token_hash'] : null,
            idempotencyKey: (string) $job['idempotency_key'],
            payload: (array) $job['payload'],
        );

        echo json_encode([
            'ok' => true,
            'checkout_id' => $result->checkout->id,
            'checkout_code' => $result->checkout->code,
            'replayed' => $result->replayed,
            'grand_total' => $result->checkout->grand_total,
        ], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($action === 'release_expired_job') {
        /** @var OrderLifecycleService $lifecycle */
        $lifecycle = $app->make(OrderLifecycleService::class);
        (new ReleaseExpiredReservationsJob(100))->handle($lifecycle);

        echo json_encode(['ok' => true], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($action === 'expire_order') {
        /** @var OrderLifecycleService $lifecycle */
        $lifecycle = $app->make(OrderLifecycleService::class);
        $expired = $lifecycle->expireIfStillPending((int) $job['order_id']);

        echo json_encode([
            'ok' => true,
            'expired' => $expired,
        ], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($action === 'transition_paid') {
        /** @var OrderLifecycleService $lifecycle */
        $lifecycle = $app->make(OrderLifecycleService::class);
        $order = $lifecycle->transition(
            orderId: (int) $job['order_id'],
            targetStatus: OrderStatus::PAID,
            actorType: 'payment_webhook',
            actorId: null,
            note: 'Konfirmasi pembayaran paralel',
        );

        echo json_encode([
            'ok' => true,
            'status' => $order->status->value,
        ], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($action === 'midtrans_webhook') {
        if (isset($job['server_key'])) {
            config(['services.midtrans.server_key' => (string) $job['server_key']]);
        }

        /** @var PaymentService $paymentService */
        $paymentService = $app->make(PaymentService::class);
        $result = $paymentService->handleMidtransWebhook((array) $job['payload']);

        echo json_encode([
            'ok' => true,
            'payment_status' => $result['payment']->status->value,
            'duplicate' => $result['duplicate'],
        ], JSON_THROW_ON_ERROR);
        exit(0);
    }

    throw new RuntimeException("Unknown worker action: {$action}");
} catch (DomainException $e) {
    echo json_encode([
        'ok' => false,
        'exception' => $e::class,
        'error_code' => $e->errorCode->value,
        'message' => $e->getMessage(),
    ], JSON_THROW_ON_ERROR);
    exit(0);
} catch (ValidationException $e) {
    echo json_encode([
        'ok' => false,
        'exception' => $e::class,
        'error_code' => 'VALIDATION_ERROR',
        'message' => $e->getMessage(),
        'errors' => $e->errors(),
    ], JSON_THROW_ON_ERROR);
    exit(0);
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'exception' => $e::class,
        'error_code' => 'INTERNAL_ERROR',
        'message' => $e->getMessage(),
    ], JSON_THROW_ON_ERROR);
    exit(0);
}
