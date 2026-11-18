<?php

namespace App\Repositories\Eloquent;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryContract;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentOrderRepository implements OrderRepositoryContract
{
    public function findByIdForUpdate(int $orderId): ?Order
    {
        return Order::query()
            ->where('id', $orderId)
            ->lockForUpdate()
            ->first();
    }

    public function findByCode(string $code): ?Order
    {
        return Order::query()
            ->where('code', $code)
            ->first();
    }

    public function loadDetails(Order $order): Order
    {
        return $order->load([
            'checkout',
            'store',
            'items' => static function ($query): void {
                $query->orderBy('id');
            },
            'items.addons' => static function ($query): void {
                $query->orderBy('id');
            },
            'statusHistories',
        ]);
    }

    /**
     * @return list<int>
     */
    public function findExpiredPendingOrderIds(CarbonInterface $cutoff, int $limit = 100): array
    {
        /** @var list<int> $ids */
        $ids = Order::query()
            ->where('status', OrderStatus::PENDING->value)
            ->where('expires_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    public function paginateForUser(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return Order::query()
            ->where('user_id', $userId)
            ->with([
                'store',
                'items' => static function ($query): void {
                    $query->orderBy('id');
                },
                'items.addons' => static function ($query): void {
                    $query->orderBy('id');
                },
                'statusHistories',
            ])
            ->latest('id')
            ->paginate($perPage);
    }
}
