<?php

namespace App\Repositories\Eloquent;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Repositories\Contracts\PaymentRepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentPaymentRepository implements PaymentRepositoryContract
{
    public function findByIdForUpdate(int $paymentId): ?Payment
    {
        return Payment::query()
            ->whereKey($paymentId)
            ->lockForUpdate()
            ->first();
    }

    public function findByExternalOrderIdForUpdate(string $externalOrderId): ?Payment
    {
        return Payment::query()
            ->where('external_order_id', $externalOrderId)
            ->lockForUpdate()
            ->first();
    }

    public function findByExternalOrderId(string $externalOrderId): ?Payment
    {
        return Payment::query()
            ->where('external_order_id', $externalOrderId)
            ->first();
    }

    public function findEventByDedupKey(
        string $externalOrderId,
        string $transactionId,
        string $transactionStatus,
    ): ?PaymentEvent {
        return PaymentEvent::query()
            ->where('external_order_id', $externalOrderId)
            ->where('transaction_id', $transactionId)
            ->where('transaction_status', $transactionStatus)
            ->first();
    }

    public function countByCheckoutId(int $checkoutId): int
    {
        return Payment::query()
            ->where('checkout_id', $checkoutId)
            ->count();
    }

    public function paginateManualForStore(
        int $storeId,
        ?PaymentStatus $status = null,
        int $perPage = 15,
        ?bool $needsReview = null,
    ): LengthAwarePaginator {
        return $this->paginateForStore(
            storeId: $storeId,
            status: $status,
            provider: PaymentProvider::MANUAL_TRANSFER,
            needsReview: $needsReview,
            perPage: $perPage,
        );
    }

    public function paginateForStore(
        int $storeId,
        ?PaymentStatus $status = null,
        ?PaymentProvider $provider = null,
        ?bool $needsReview = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        return Payment::query()
            ->whereHas('checkout.orders', static function ($query) use ($storeId): void {
                $query->where('store_id', $storeId);
            })
            ->when($provider !== null, static function ($query) use ($provider): void {
                $query->where('provider', $provider->value);
            })
            ->when($status !== null, static function ($query) use ($status): void {
                $query->where('status', $status->value);
            })
            ->when($needsReview !== null, static function ($query) use ($needsReview): void {
                $query->where('needs_review', $needsReview);
            })
            ->with([
                'checkout.orders' => static function ($query) use ($storeId): void {
                    $query->where('store_id', $storeId)->orderBy('id');
                },
                'verifier:id,name,email',
            ])
            ->latest('id')
            ->paginate($perPage);
    }

    public function paginateForAdmin(
        ?PaymentStatus $status = null,
        ?PaymentProvider $provider = null,
        ?bool $needsReview = null,
        int $perPage = 15,
    ): LengthAwarePaginator {
        return Payment::query()
            ->when($provider !== null, static function ($query) use ($provider): void {
                $query->where('provider', $provider->value);
            })
            ->when($status !== null, static function ($query) use ($status): void {
                $query->where('status', $status->value);
            })
            ->when($needsReview !== null, static function ($query) use ($needsReview): void {
                $query->where('needs_review', $needsReview);
            })
            ->with([
                'checkout.orders' => static function ($query): void {
                    $query->orderBy('id');
                },
                'verifier:id,name,email',
            ])
            ->latest('id')
            ->paginate($perPage);
    }

    public function findManualForStore(int $storeId, int $paymentId): ?Payment
    {
        return Payment::query()
            ->whereKey($paymentId)
            ->where('provider', PaymentProvider::MANUAL_TRANSFER->value)
            ->whereHas('checkout.orders', static function ($query) use ($storeId): void {
                $query->where('store_id', $storeId);
            })
            ->with(['checkout.orders', 'verifier:id,name,email'])
            ->first();
    }
}
