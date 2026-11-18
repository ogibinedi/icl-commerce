<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface OrderRepositoryContract
{
    public function findByIdForUpdate(int $orderId): ?Order;

    public function findByCode(string $code): ?Order;

    public function loadDetails(Order $order): Order;

    /**
     * @return list<int>
     */
    public function findExpiredPendingOrderIds(CarbonInterface $cutoff, int $limit = 100): array;

    public function paginateForUser(int $userId, int $perPage = 15): LengthAwarePaginator;
}
