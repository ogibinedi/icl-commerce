<?php

namespace App\Repositories\Contracts;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface OrderRepositoryContract
{
    public function findByIdForUpdate(int $orderId): ?Order;

    public function findByIdForStore(int $storeId, int $orderId): ?Order;

    public function findByIdForStoreForUpdate(int $storeId, int $orderId): ?Order;

    public function findByCode(string $code): ?Order;

    public function loadDetails(Order $order): Order;

    /**
     * @return list<int>
     */
    public function findExpiredPendingOrderIds(CarbonInterface $cutoff, int $limit = 100): array;

    /**
     * @return list<int>
     */
    public function findTimedOutVerificationOrderIds(CarbonInterface $enteredCutoff, int $limit = 100): array;

    /**
     * @return list<int>
     */
    public function findDeliveredShippedOrderIdsForAutoComplete(CarbonInterface $cutoff, int $limit = 100): array;

    public function paginateForUser(int $userId, ?OrderStatus $status = null, int $perPage = 15): LengthAwarePaginator;

    public function paginateForStore(
        int $storeId,
        ?OrderStatus $status = null,
        int $perPage = 15,
        ?string $search = null,
    ): LengthAwarePaginator;
}
