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

    public function findByIdForStore(int $storeId, int $orderId): ?Order
    {
        return Order::query()
            ->where('id', $orderId)
            ->where('store_id', $storeId)
            ->first();
    }

    public function findByIdForStoreForUpdate(int $storeId, int $orderId): ?Order
    {
        return Order::query()
            ->where('id', $orderId)
            ->where('store_id', $storeId)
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
            'checkout.payments' => static function ($query): void {
                $query->latest('id');
            },
            'store',
            'shipment',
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

    /**
     * @return list<int>
     */
    public function findTimedOutVerificationOrderIds(CarbonInterface $enteredCutoff, int $limit = 100): array
    {
        /** @var list<int> $ids */
        $ids = Order::query()
            ->where('status', OrderStatus::AWAITING_VERIFICATION->value)
            ->whereRaw(
                'COALESCE((SELECT MAX(osh.created_at) FROM order_status_histories osh WHERE osh.order_id = orders.id AND osh.to_status = ?), orders.updated_at) <= ?',
                [OrderStatus::AWAITING_VERIFICATION->value, $enteredCutoff],
            )
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    /**
     * @return list<int>
     */
    public function findDeliveredShippedOrderIdsForAutoComplete(CarbonInterface $cutoff, int $limit = 100): array
    {
        /** @var list<int> $ids */
        $ids = Order::query()
            ->where('status', OrderStatus::SHIPPED->value)
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    public function paginateForUser(int $userId, ?OrderStatus $status = null, int $perPage = 15): LengthAwarePaginator
    {
        return Order::query()
            ->where('user_id', $userId)
            ->when($status !== null, static function ($query) use ($status): void {
                $query->where('status', $status->value);
            })
            ->with([
                'checkout:id,code,grand_total,expires_at,customer_snapshot',
                'store',
                'shipment',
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

    public function paginateForStore(
        int $storeId,
        ?OrderStatus $status = null,
        int $perPage = 15,
        ?string $search = null,
    ): LengthAwarePaginator {
        $normalizedSearch = $search !== null ? trim($search) : '';

        return Order::query()
            ->where('store_id', $storeId)
            ->when($status !== null, static function ($query) use ($status): void {
                $query->where('status', $status->value);
            })
            ->when($normalizedSearch !== '', static function ($query) use ($normalizedSearch): void {
                $like = '%'.addcslashes($normalizedSearch, '%_\\').'%';
                $query->where(static function ($nested) use ($like): void {
                    $nested->where('code', 'like', $like)
                        ->orWhereHas('checkout', static function ($checkoutQuery) use ($like): void {
                            $checkoutQuery->where('code', 'like', $like)
                                ->orWhere('customer_snapshot->name', 'like', $like)
                                ->orWhere('customer_snapshot->email', 'like', $like);
                        });
                });
            })
            ->with([
                'checkout.payments' => static function ($query): void {
                    $query->latest('id');
                },
                'store',
                'shipment',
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
