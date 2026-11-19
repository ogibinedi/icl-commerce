<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Checkout;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Repositories\Contracts\CheckoutRepositoryContract;
use App\Repositories\Contracts\PaymentRepositoryContract;
use App\Services\Contracts\PaymentGatewayInterface;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly PaymentRepositoryContract $payments,
        private readonly CheckoutRepositoryContract $checkouts,
        private readonly CheckoutService $checkoutService,
        private readonly OrderLifecycleService $orderLifecycle,
        private readonly PaymentGatewayInterface $gateway,
        private readonly OrderNotificationService $notifications,
    ) {}

    public function initiateMidtransPayment(
        string $checkoutCode,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
        bool $forceRetry = false,
    ): Payment {
        $checkout = $this->checkoutService->getAuthorizedCheckout(
            $checkoutCode,
            $user,
            $guestTokenHash,
            $rawGuestAccessToken,
        );

        $this->assertCheckoutPayableOrExpire($checkout);

        if (! $forceRetry) {
            /** @var ?Payment $existingPending */
            $existingPending = $checkout->payments
                ->first(static fn (Payment $p): bool => $p->provider === PaymentProvider::MIDTRANS
                    && $p->status === PaymentStatus::PENDING
                    && is_string($p->snap_token)
                    && $p->snap_token !== '');

            if ($existingPending !== null) {
                return $existingPending;
            }
        }

        $attempt = $this->payments->countByCheckoutId($checkout->id) + 1;
        $externalOrderId = $this->generateExternalOrderId($checkout->code, 'M', $attempt);
        $snapPayload = $this->buildMidtransSnapPayload($checkout, $externalOrderId);

        // Execute outbound Midtrans HTTP call outside DB locks.
        $snapResult = $this->gateway->createSnapTransaction($snapPayload);

        return DB::transaction(function () use ($checkout, $externalOrderId, $snapResult): Payment {
            $lockedCheckout = Checkout::query()->whereKey($checkout->id)->lockForUpdate()->firstOrFail();
            $lockedOrders = Order::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lockedOrders as $order) {
                if ($order->status !== OrderStatus::PENDING) {
                    throw new InvalidStateTransitionException($order->status, OrderStatus::PAID);
                }
            }

            // Acquire canonical payment locks (checkouts -> orders id ASC -> payments id ASC) before mutating.
            $lockedPayments = Payment::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lockedPayments as $lockedPayment) {
                if (
                    $lockedPayment->provider === PaymentProvider::MIDTRANS
                    && $lockedPayment->status === PaymentStatus::PENDING
                ) {
                    $lockedPayment->status = PaymentStatus::EXPIRED;
                    $lockedPayment->save();
                }
            }

            return Payment::query()->create([
                'checkout_id' => $lockedCheckout->id,
                'external_order_id' => $externalOrderId,
                'provider' => PaymentProvider::MIDTRANS,
                'method' => 'snap',
                'status' => PaymentStatus::PENDING,
                'gross_amount' => $lockedCheckout->grand_total,
                'snap_token' => $snapResult['snap_token'],
                'redirect_url' => $snapResult['redirect_url'],
                'payload' => [
                    'snap_response' => $snapResult['raw_response'],
                ],
            ]);
        }, 3);
    }

    /**
     * Process an inbound Midtrans webhook notification with SHA-512 signature check,
     * row-level locking, payment_events deduplication, and exact Rupiah verification.
     *
     * @param  array<string, mixed>  $payload
     * @return array{payment: Payment, duplicate: bool, late_settlement: bool}
     */
    public function handleMidtransWebhook(array $payload): array
    {
        $externalOrderId = trim((string) ($payload['order_id'] ?? ''));
        $statusCode = trim((string) ($payload['status_code'] ?? ''));
        $grossAmount = trim((string) ($payload['gross_amount'] ?? ''));
        $signatureKey = trim((string) ($payload['signature_key'] ?? ''));
        $transactionId = trim((string) ($payload['transaction_id'] ?? ''));
        $transactionStatus = strtolower(trim((string) ($payload['transaction_status'] ?? '')));
        $fraudStatus = isset($payload['fraud_status']) && is_string($payload['fraud_status']) && trim($payload['fraud_status']) !== ''
            ? strtolower(trim($payload['fraud_status']))
            : null;
        $paymentType = isset($payload['payment_type']) && is_string($payload['payment_type']) && trim($payload['payment_type']) !== ''
            ? trim($payload['payment_type'])
            : null;

        if ($externalOrderId === '' || $statusCode === '' || $grossAmount === '' || $transactionId === '' || $transactionStatus === '') {
            throw ValidationException::withMessages([
                'payload' => ['Payload webhook Midtrans tidak lengkap.'],
            ]);
        }

        $signatureValid = $this->gateway->verifyWebhookSignature(
            $externalOrderId,
            $statusCode,
            $grossAmount,
            $signatureKey,
        );

        if (! $signatureValid) {
            Log::warning('Midtrans webhook rejected due to invalid SHA-512 signature.', [
                'external_order_id' => $externalOrderId,
                'transaction_id' => $transactionId,
                'transaction_status' => $transactionStatus,
            ]);

            abort(403, 'Signature webhook Midtrans tidak valid.');
        }

        // Unlocked pre-lookup to obtain checkout_id before locking in canonical order:
        // checkouts -> orders (id ASC) -> payments (id ASC) -> inventories (variant_id ASC).
        $lookupPayment = $this->payments->findByExternalOrderId($externalOrderId);
        if ($lookupPayment === null) {
            abort(404, 'Transaksi pembayaran tidak ditemukan.');
        }

        return DB::transaction(function () use (
            $lookupPayment,
            $externalOrderId,
            $grossAmount,
            $transactionId,
            $transactionStatus,
            $fraudStatus,
            $paymentType,
            $payload
        ): array {
            $lockedCheckout = Checkout::query()
                ->whereKey($lookupPayment->checkout_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrders = Order::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedPayments = Payment::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Payment $payment */
            $payment = $lockedPayments->firstWhere('id', $lookupPayment->id);
            if ($payment === null) {
                abort(404, 'Transaksi pembayaran tidak ditemukan.');
            }

            $existingEvent = $this->payments->findEventByDedupKey(
                $externalOrderId,
                $transactionId,
                $transactionStatus,
            );

            if ($existingEvent !== null) {
                return [
                    'payment' => $payment,
                    'duplicate' => true,
                    'late_settlement' => false,
                ];
            }

            if (! Money::matchesGatewayAmount($payment->gross_amount, $grossAmount)) {
                Log::warning('Midtrans webhook amount mismatch detected.', [
                    'payment_id' => $payment->id,
                    'external_order_id' => $externalOrderId,
                    'expected_rupiah' => $payment->gross_amount,
                    'received_gross_amount' => $grossAmount,
                ]);

                throw ValidationException::withMessages([
                    'gross_amount' => ['Nominal pembayaran tidak sesuai dengan tagihan.'],
                ]);
            }

            try {
                PaymentEvent::query()->create([
                    'payment_id' => $payment->id,
                    'external_order_id' => $externalOrderId,
                    'transaction_id' => $transactionId,
                    'transaction_status' => $transactionStatus,
                    'fraud_status' => $fraudStatus,
                    'signature_valid' => true,
                    'raw_payload' => $payload,
                    'processed_at' => now(),
                ]);
            } catch (QueryException $e) {
                if ($this->isDuplicatePaymentEventException($e)) {
                    return [
                        'payment' => $payment,
                        'duplicate' => true,
                        'late_settlement' => false,
                    ];
                }

                throw $e;
            }

            $lateSettlement = false;
            $existingPayload = is_array($payment->payload) ? $payment->payload : [];
            $existingPayload['last_webhook'] = [
                'transaction_id' => $transactionId,
                'transaction_status' => $transactionStatus,
                'fraud_status' => $fraudStatus,
                'payment_type' => $paymentType,
                'received_at' => now()->utc()->toIso8601ZuluString(),
            ];

            if ($paymentType !== null) {
                $payment->method = $paymentType;
            }

            $isSettled = $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && ($fraudStatus === null || $fraudStatus === 'accept'));

            if ($isSettled) {
                $closedOrders = $lockedOrders->filter(
                    static fn (Order $o): bool => in_array($o->status, [OrderStatus::EXPIRED, OrderStatus::CANCELLED], true),
                );
                $openOrders = $lockedOrders->filter(
                    static fn (Order $o): bool => in_array($o->status, [OrderStatus::PENDING, OrderStatus::AWAITING_VERIFICATION], true),
                );

                if ($closedOrders->isNotEmpty()) {
                    $lateSettlement = true;
                    $existingPayload['late_settlement_after_order_closed'] = true;
                    $payment->status = PaymentStatus::PAID;
                    $payment->needs_review = true;
                    $payment->review_reason = $openOrders->isNotEmpty()
                        ? 'Sebagian pesanan telah kedaluwarsa/dibatalkan saat pembayaran dikonfirmasi (memerlukan refund parsial manual).'
                        : 'Pembayaran diterima setelah pesanan kedaluwarsa atau dibatalkan.';
                    $payment->verified_at = $payment->verified_at ?? now();
                    $payment->payload = $existingPayload;
                    $payment->save();

                    Log::error('Midtrans late settlement received after order expired or cancelled; manual refund review required.', [
                        'payment_id' => $payment->id,
                        'checkout_id' => $payment->checkout_id,
                        'external_order_id' => $externalOrderId,
                        'transaction_id' => $transactionId,
                        'open_order_ids' => $openOrders->pluck('id')->all(),
                        'closed_order_ids' => $closedOrders->pluck('id')->all(),
                    ]);

                    foreach ($openOrders as $openOrder) {
                        $paidOrder = $this->orderLifecycle->transition(
                            orderId: $openOrder->id,
                            targetStatus: OrderStatus::PAID,
                            actorType: 'payment_webhook',
                            actorId: null,
                            note: "Pembayaran Midtrans terkonfirmasi parsial ({$transactionId}).",
                        );
                        $this->notifications->notifyOrderPaid($paidOrder);
                    }

                    return [
                        'payment' => $payment->refresh(),
                        'duplicate' => false,
                        'late_settlement' => true,
                    ];
                }

                $payment->status = PaymentStatus::PAID;
                $payment->verified_at = $payment->verified_at ?? now();
                $payment->payload = $existingPayload;
                $payment->save();

                foreach ($openOrders as $order) {
                    $paidOrder = $this->orderLifecycle->transition(
                        orderId: $order->id,
                        targetStatus: OrderStatus::PAID,
                        actorType: 'payment_webhook',
                        actorId: null,
                        note: "Pembayaran Midtrans terkonfirmasi ({$transactionId}).",
                    );
                    $this->notifications->notifyOrderPaid($paidOrder);
                }
            } elseif (in_array($transactionStatus, ['deny', 'cancel'], true)) {
                if ($payment->status === PaymentStatus::PENDING) {
                    $payment->status = PaymentStatus::FAILED;
                }
                $payment->payload = $existingPayload;
                $payment->save();
            } elseif ($transactionStatus === 'expire') {
                if ($payment->status === PaymentStatus::PENDING) {
                    $payment->status = PaymentStatus::EXPIRED;
                }
                $payment->payload = $existingPayload;
                $payment->save();

                if ($lockedCheckout->expires_at !== null && $lockedCheckout->expires_at->isPast()) {
                    foreach ($lockedOrders as $lockedOrder) {
                        if ($lockedOrder->status === OrderStatus::PENDING) {
                            $this->orderLifecycle->expireIfStillPending($lockedOrder->id);
                        }
                    }
                }
            } elseif (in_array($transactionStatus, ['refund', 'partial_refund'], true)) {
                $payment->status = PaymentStatus::REFUNDED;
                $payment->payload = $existingPayload;
                $payment->save();

                foreach ($lockedOrders as $order) {
                    if (in_array($order->status, [OrderStatus::PAID, OrderStatus::PACKED], true)) {
                        $this->orderLifecycle->transition(
                            orderId: $order->id,
                            targetStatus: OrderStatus::REFUNDED,
                            actorType: 'payment_webhook',
                            actorId: null,
                            note: "Dana dikembalikan melalui Midtrans ({$transactionId}).",
                        );
                    }
                }
            } else {
                // Pending or fraud challenge: keep PENDING and record latest webhook metadata.
                $payment->payload = $existingPayload;
                $payment->save();
            }

            return [
                'payment' => $payment->refresh(),
                'duplicate' => false,
                'late_settlement' => $lateSettlement,
            ];
        }, 3);
    }

    /**
     * Initiate or retrieve a pending manual bank transfer instruction for a checkout.
     *
     * @return array{payment: Payment, bank_accounts: list<array<string, string>>}
     */
    public function initiateManualTransfer(
        string $checkoutCode,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
        ?string $bankCode = null,
    ): array {
        $checkout = $this->checkoutService->getAuthorizedCheckout(
            $checkoutCode,
            $user,
            $guestTokenHash,
            $rawGuestAccessToken,
        );

        $this->assertCheckoutPayableOrExpire($checkout);

        $payment = DB::transaction(function () use ($checkout, $bankCode): Payment {
            $lockedCheckout = Checkout::query()->whereKey($checkout->id)->lockForUpdate()->firstOrFail();
            Order::query()->where('checkout_id', $lockedCheckout->id)->orderBy('id')->lockForUpdate()->get();

            $lockedPayments = Payment::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $existing = $lockedPayments->reverse()->first(
                static fn (Payment $p): bool => $p->provider === PaymentProvider::MANUAL_TRANSFER
                    && $p->status === PaymentStatus::PENDING,
            );

            if ($existing !== null) {
                if ($bankCode !== null && $bankCode !== '') {
                    $payload = is_array($existing->payload) ? $existing->payload : [];
                    $payload['selected_bank_code'] = strtoupper(trim($bankCode));
                    $existing->method = 'bank_transfer_'.strtolower(trim($bankCode));
                    $existing->payload = $payload;
                    $existing->save();
                }

                return $existing;
            }

            $attempt = $this->payments->countByCheckoutId($lockedCheckout->id) + 1;
            $externalOrderId = $this->generateExternalOrderId($lockedCheckout->code, 'T', $attempt);

            return Payment::query()->create([
                'checkout_id' => $lockedCheckout->id,
                'external_order_id' => $externalOrderId,
                'provider' => PaymentProvider::MANUAL_TRANSFER,
                'method' => $bankCode !== null && $bankCode !== ''
                    ? 'bank_transfer_'.strtolower(trim($bankCode))
                    : 'bank_transfer',
                'status' => PaymentStatus::PENDING,
                'gross_amount' => $lockedCheckout->grand_total,
                'payload' => [
                    'selected_bank_code' => $bankCode !== null ? strtoupper(trim($bankCode)) : null,
                ],
            ]);
        }, 3);

        /** @var list<array<string, string>> $bankAccounts */
        $bankAccounts = config('commerce.manual_transfer.bank_accounts', []);

        return [
            'payment' => $payment,
            'bank_accounts' => $bankAccounts,
        ];
    }

    /**
     * Store a validated manual transfer proof on the private disk and move orders to AWAITING_VERIFICATION.
     *
     * @param  array{bank_name?: ?string, sender_name?: ?string, transfer_note?: ?string}  $metadata
     * @return array{payment: Payment, checkout: Checkout}
     */
    public function uploadManualProof(
        string $checkoutCode,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
        UploadedFile $proofFile,
        array $metadata = [],
    ): array {
        $checkout = $this->checkoutService->getAuthorizedCheckout(
            $checkoutCode,
            $user,
            $guestTokenHash,
            $rawGuestAccessToken,
        );

        $safeExtension = $this->validateProofFileBinary($proofFile);

        $disk = (string) config('commerce.manual_transfer.proof_disk', 'local');
        $storedPath = sprintf('payment-proofs/%s/%s.%s', $checkout->code, (string) Str::uuid(), $safeExtension);

        $contents = file_get_contents($proofFile->getRealPath());
        if ($contents === false) {
            throw ValidationException::withMessages([
                'proof' => ['Berkas bukti transfer tidak dapat dibaca.'],
            ]);
        }

        Storage::disk($disk)->put($storedPath, $contents);
        $previousPathToDelete = null;

        try {
            $payment = DB::transaction(function () use (
                $checkout,
                $user,
                $storedPath,
                $proofFile,
                $metadata,
                &$previousPathToDelete
            ): Payment {
                $lockedCheckout = Checkout::query()->whereKey($checkout->id)->lockForUpdate()->firstOrFail();
                $orders = Order::query()
                    ->where('checkout_id', $lockedCheckout->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($orders->isEmpty()) {
                    abort(404, 'Pesanan tidak ditemukan.');
                }

                $allPending = $orders->every(static fn (Order $o): bool => $o->status === OrderStatus::PENDING);
                if ($allPending && $lockedCheckout->expires_at !== null && $lockedCheckout->expires_at->isPast()) {
                    throw new InvalidStateTransitionException(OrderStatus::PENDING, OrderStatus::AWAITING_VERIFICATION);
                }

                foreach ($orders as $order) {
                    if (! in_array($order->status, [OrderStatus::PENDING, OrderStatus::AWAITING_VERIFICATION], true)) {
                        throw new InvalidStateTransitionException($order->status, OrderStatus::AWAITING_VERIFICATION);
                    }
                }

                $lockedPayments = Payment::query()
                    ->where('checkout_id', $lockedCheckout->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                /** @var ?Payment $payment */
                $payment = $lockedPayments->reverse()->first(
                    static fn (Payment $p): bool => $p->provider === PaymentProvider::MANUAL_TRANSFER
                        && $p->status === PaymentStatus::PENDING,
                );

                if ($payment === null) {
                    $attempt = $this->payments->countByCheckoutId($lockedCheckout->id) + 1;
                    $payment = Payment::query()->create([
                        'checkout_id' => $lockedCheckout->id,
                        'external_order_id' => $this->generateExternalOrderId($lockedCheckout->code, 'T', $attempt),
                        'provider' => PaymentProvider::MANUAL_TRANSFER,
                        'method' => 'bank_transfer',
                        'status' => PaymentStatus::PENDING,
                        'gross_amount' => $lockedCheckout->grand_total,
                    ]);
                } elseif (is_string($payment->proof_path) && $payment->proof_path !== '') {
                    $previousPathToDelete = $payment->proof_path;
                }

                $existingPayload = is_array($payment->payload) ? $payment->payload : [];
                $existingPayload['manual_proof'] = [
                    'bank_name' => isset($metadata['bank_name']) ? trim((string) $metadata['bank_name']) : null,
                    'sender_name' => isset($metadata['sender_name']) ? trim((string) $metadata['sender_name']) : null,
                    'transfer_note' => isset($metadata['transfer_note']) ? trim((string) $metadata['transfer_note']) : null,
                    'mime_type' => $proofFile->getMimeType(),
                    'uploaded_at' => now()->utc()->toIso8601ZuluString(),
                ];

                $payment->proof_path = $storedPath;
                $payment->payload = $existingPayload;
                $payment->save();

                $actorType = $user !== null ? 'customer' : 'guest';
                foreach ($orders as $order) {
                    if ($order->status === OrderStatus::PENDING) {
                        $this->orderLifecycle->transition(
                            orderId: $order->id,
                            targetStatus: OrderStatus::AWAITING_VERIFICATION,
                            actorType: $actorType,
                            actorId: $user?->id,
                            note: 'Bukti transfer bank manual diunggah pembeli.',
                        );
                    }
                }

                return $payment->refresh();
            }, 3);
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($storedPath);

            throw $e;
        }

        if ($previousPathToDelete !== null && $previousPathToDelete !== $storedPath) {
            Storage::disk($disk)->delete($previousPathToDelete);
        }

        return [
            'payment' => $payment,
            'checkout' => $this->checkouts->loadDetails($checkout->refresh()),
        ];
    }

    public function listStoreManualPayments(
        int $storeId,
        ?PaymentStatus $status = null,
        int $perPage = 15,
        ?bool $needsReview = null,
    ): LengthAwarePaginator {
        return $this->payments->paginateManualForStore($storeId, $status, min(max($perPage, 1), 50), $needsReview);
    }

    public function listStorePayments(
        int $storeId,
        ?PaymentStatus $status = null,
        ?PaymentProvider $provider = null,
        ?bool $needsReview = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        return $this->payments->paginateForStore(
            storeId: $storeId,
            status: $status,
            provider: $provider,
            needsReview: $needsReview,
            perPage: min(max($perPage, 1), 50),
        );
    }

    public function listAdminPayments(
        ?PaymentStatus $status = null,
        ?PaymentProvider $provider = null,
        ?bool $needsReview = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        return $this->payments->paginateForAdmin(
            status: $status,
            provider: $provider,
            needsReview: $needsReview,
            perPage: min(max($perPage, 1), 50),
        );
    }

    /**
     * @return array{disk: string, path: string, download_name: string}
     */
    public function getPrivateProofForStore(int $storeId, int $paymentId): array
    {
        $payment = $this->payments->findManualForStore($storeId, $paymentId);
        if ($payment === null || ! is_string($payment->proof_path) || $payment->proof_path === '') {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        $disk = (string) config('commerce.manual_transfer.proof_disk', 'local');
        if (! Storage::disk($disk)->exists($payment->proof_path)) {
            abort(404, 'Berkas bukti transfer tidak ditemukan di penyimpanan.');
        }

        $ext = pathinfo($payment->proof_path, PATHINFO_EXTENSION) ?: 'bin';

        return [
            'disk' => $disk,
            'path' => $payment->proof_path,
            'download_name' => sprintf('proof-%s.%s', $payment->external_order_id, $ext),
        ];
    }

    public function verifyManualPayment(
        int $storeId,
        int $paymentId,
        string $decision,
        User $admin,
        ?string $note = null,
    ): Payment {
        $scopedPayment = $this->payments->findManualForStore($storeId, $paymentId);
        if ($scopedPayment === null) {
            abort(404, 'Pembayaran transfer manual tidak ditemukan di toko ini.');
        }

        // Follow canonical locking order: checkouts -> orders (id ASC) -> payments (id ASC) -> inventories.
        return DB::transaction(function () use ($scopedPayment, $paymentId, $decision, $admin, $note): Payment {
            $lockedCheckout = Checkout::query()
                ->whereKey($scopedPayment->checkout_id)
                ->lockForUpdate()
                ->firstOrFail();

            $orders = Order::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedPayments = Payment::query()
                ->where('checkout_id', $lockedCheckout->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Payment $payment */
            $payment = $lockedPayments->firstWhere('id', $paymentId);
            if ($payment === null || $payment->provider !== PaymentProvider::MANUAL_TRANSFER) {
                abort(404, 'Pembayaran transfer manual tidak ditemukan.');
            }

            if ($payment->status !== PaymentStatus::PENDING) {
                throw new InvalidStateTransitionException(
                    OrderStatus::AWAITING_VERIFICATION,
                    $decision === 'approve' ? OrderStatus::PAID : OrderStatus::PENDING,
                );
            }

            if (! is_string($payment->proof_path) || $payment->proof_path === '') {
                throw ValidationException::withMessages([
                    'payment' => ['Pembeli belum mengunggah bukti transfer.'],
                ]);
            }

            $existingPayload = is_array($payment->payload) ? $payment->payload : [];
            $existingPayload['verification'] = [
                'decision' => $decision,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'verified_by' => $admin->id,
                'verified_at' => now()->utc()->toIso8601ZuluString(),
            ];

            if ($decision === 'approve') {
                $payment->status = PaymentStatus::PAID;
                $payment->verified_by = $admin->id;
                $payment->verified_at = now();
                $payment->payload = $existingPayload;
                $payment->save();

                foreach ($orders as $order) {
                    if ($order->status === OrderStatus::AWAITING_VERIFICATION) {
                        $paidOrder = $this->orderLifecycle->transition(
                            orderId: $order->id,
                            targetStatus: OrderStatus::PAID,
                            actorType: 'store_admin',
                            actorId: $admin->id,
                            note: $note !== null && trim($note) !== ''
                                ? trim($note)
                                : 'Transfer bank manual diverifikasi dan disetujui admin.',
                        );
                        $this->notifications->notifyOrderPaid($paidOrder);
                    }
                }
            } else {
                $payment->status = PaymentStatus::FAILED;
                $payment->verified_by = $admin->id;
                $payment->verified_at = now();
                $payment->payload = $existingPayload;
                $payment->save();

                $refreshedExpiresAt = now()->addMinutes(max(1, (int) config('commerce.checkout.ttl_minutes', 60)));
                $lockedCheckout->expires_at = $refreshedExpiresAt;
                $lockedCheckout->save();

                foreach ($orders as $order) {
                    if ($order->status === OrderStatus::AWAITING_VERIFICATION) {
                        $order->expires_at = $refreshedExpiresAt;
                        $order->save();

                        $this->orderLifecycle->transition(
                            orderId: $order->id,
                            targetStatus: OrderStatus::PENDING,
                            actorType: 'store_admin',
                            actorId: $admin->id,
                            note: $note !== null && trim($note) !== ''
                                ? trim($note)
                                : 'Bukti transfer ditolak admin. Pembeli dapat mengunggah ulang atau memilih metode lain.',
                        );
                    }
                }
            }

            return $payment->load(['checkout.orders', 'verifier:id,name,email']);
        }, 3);
    }

    private function assertCheckoutPayableOrExpire(Checkout $checkout): void
    {
        $checkout->loadMissing(['orders', 'payments']);

        if ($checkout->orders->isEmpty()) {
            abort(404, 'Pesanan pada checkout ini tidak ditemukan.');
        }

        if ($checkout->expires_at !== null && $checkout->expires_at->isPast()) {
            foreach ($checkout->orders as $order) {
                if ($order->status === OrderStatus::PENDING) {
                    $this->orderLifecycle->expireIfStillPending($order->id);
                }
            }

            throw new InvalidStateTransitionException(OrderStatus::PENDING, OrderStatus::EXPIRED);
        }

        foreach ($checkout->orders as $order) {
            if ($order->status !== OrderStatus::PENDING) {
                throw new InvalidStateTransitionException($order->status, OrderStatus::PAID);
            }
        }
    }

    /**
     * Build a Midtrans Snap payload whose item_details sum matches grand_total to the exact Rupiah.
     *
     * @return array<string, mixed>
     */
    private function buildMidtransSnapPayload(Checkout $checkout, string $externalOrderId): array
    {
        $checkout->loadMissing(['orders.items.addons']);

        $itemDetails = [];
        $itemsSum = 0;

        foreach ($checkout->orders as $order) {
            foreach ($order->items as $item) {
                $addonsUnitPrice = (int) $item->addons->sum('price_snapshot');
                $unitPrice = $item->price_snapshot + $addonsUnitPrice;
                $itemsSum += $unitPrice * $item->qty;

                $itemDetails[] = [
                    'id' => Str::limit($item->sku_snapshot, 50, ''),
                    'price' => $unitPrice,
                    'quantity' => $item->qty,
                    'name' => Str::limit($item->product_name_snapshot, 50, ''),
                ];
            }

            if ($order->shipping_cost > 0) {
                $itemsSum += $order->shipping_cost;
                $itemDetails[] = [
                    'id' => 'SHIP-'.$order->id,
                    'price' => $order->shipping_cost,
                    'quantity' => 1,
                    'name' => Str::limit('Ongkir '.$order->code, 50, ''),
                ];
            }
        }

        // Fallback safety in case of rounding/discount adjustments in future phases.
        if ($itemsSum !== $checkout->grand_total) {
            $itemDetails = [[
                'id' => $checkout->code,
                'price' => $checkout->grand_total,
                'quantity' => 1,
                'name' => Str::limit('Pembayaran '.$checkout->code, 50, ''),
            ]];
        }

        $remainingMinutes = $checkout->expires_at !== null
            ? max(1, (int) ceil(now()->diffInSeconds($checkout->expires_at, false) / 60))
            : max(1, (int) config('commerce.checkout.ttl_minutes', 60));

        $customer = is_array($checkout->customer_snapshot) ? $checkout->customer_snapshot : [];

        return [
            'transaction_details' => [
                'order_id' => $externalOrderId,
                'gross_amount' => $checkout->grand_total,
            ],
            'customer_details' => [
                'first_name' => (string) ($customer['name'] ?? 'Pembeli'),
                'email' => (string) ($customer['email'] ?? ''),
                'phone' => (string) ($customer['phone'] ?? ''),
            ],
            'item_details' => $itemDetails,
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => $remainingMinutes,
            ],
        ];
    }

    private function validateProofFileBinary(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'proof' => ['Berkas bukti transfer tidak valid.'],
            ]);
        }

        $header = file_get_contents($realPath, false, null, 0, 16);
        if (! is_string($header) || $header === '') {
            throw ValidationException::withMessages([
                'proof' => ['Berkas bukti transfer kosong atau rusak.'],
            ]);
        }

        if (str_starts_with($header, '%PDF-')) {
            return 'pdf';
        }

        $imageInfo = @getimagesize($realPath);
        if ($imageInfo === false) {
            throw ValidationException::withMessages([
                'proof' => ['Bukti transfer harus berupa gambar JPG, PNG, WebP, atau dokumen PDF yang valid.'],
            ]);
        }

        $imageType = (int) ($imageInfo[2] ?? 0);

        return match ($imageType) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => throw ValidationException::withMessages([
                'proof' => ['Format gambar bukti transfer tidak didukung (gunakan JPG, PNG, WebP, atau PDF).'],
            ]),
        };
    }

    private function generateExternalOrderId(string $checkoutCode, string $channelPrefix, int $attempt): string
    {
        return sprintf('%s-%s%d-%s', $checkoutCode, $channelPrefix, $attempt, Str::upper(Str::random(4)));
    }

    private function isDuplicatePaymentEventException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            && $driverCode === 1062
            && str_contains($exception->getMessage(), 'uniq_payment_event_dedup');
    }
}
