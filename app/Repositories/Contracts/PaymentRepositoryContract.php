<?php

namespace App\Repositories\Contracts;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PaymentRepositoryContract
{
    public function findByIdForUpdate(int $paymentId): ?Payment;

    public function findByExternalOrderIdForUpdate(string $externalOrderId): ?Payment;

    public function findByExternalOrderId(string $externalOrderId): ?Payment;

    public function findEventByDedupKey(
        string $externalOrderId,
        string $transactionId,
        string $transactionStatus,
    ): ?PaymentEvent;

    public function countByCheckoutId(int $checkoutId): int;

    public function paginateManualForStore(
        int $storeId,
        ?PaymentStatus $status = null,
        int $perPage = 15,
    ): LengthAwarePaginator;

    public function findManualForStore(int $storeId, int $paymentId): ?Payment;
}
