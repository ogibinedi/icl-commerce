<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Repositories\Contracts\InventoryRepositoryContract;
use App\Repositories\Contracts\OrderRepositoryContract;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderLifecycleService
{
    public function __construct(
        private readonly OrderRepositoryContract $orders,
        private readonly InventoryRepositoryContract $inventories,
    ) {}

    /**
     * Transition an order to a new status under a row-level lock, applying atomic stock updates
     * in canonical variant_id ASC order and recording immutable audit trails.
     */
    public function transition(
        int $orderId,
        OrderStatus $targetStatus,
        string $actorType,
        ?int $actorId = null,
        ?string $note = null,
    ): Order {
        $order = DB::transaction(function () use ($orderId, $targetStatus, $actorType, $actorId, $note): Order {
            $order = $this->orders->findByIdForUpdate($orderId);
            if ($order === null) {
                abort(404, 'Pesanan tidak ditemukan.');
            }

            $order->load(['items.addons']);

            return $this->applyLockedTransition($order, $targetStatus, $actorType, $actorId, $note);
        }, 3);

        return $this->orders->loadDetails($order);
    }

    /**
     * Refund an order cleanly under row lock: releases reserved stock if unshipped,
     * optionally restocks returned physical inventory if already shipped, and marks
     * checkout payment refunded once every order in that checkout is refunded.
     */
    public function refundOrder(
        int $orderId,
        int $adminId,
        string $reason,
        bool $restockShippedItems = false,
    ): Order {
        $refundedOrder = DB::transaction(function () use ($orderId, $adminId, $reason, $restockShippedItems): Order {
            $lockedOrder = $this->orders->findByIdForUpdate($orderId);
            if ($lockedOrder === null) {
                abort(404, 'Pesanan tidak ditemukan.');
            }

            $previousStatus = $lockedOrder->status;
            $lockedOrder->load(['items.addons']);

            $updated = $this->applyLockedTransition(
                order: $lockedOrder,
                targetStatus: OrderStatus::REFUNDED,
                actorType: 'store_admin',
                actorId: $adminId,
                note: trim($reason),
            );

            if ($previousStatus === OrderStatus::SHIPPED && $restockShippedItems) {
                $qtyByVariant = $this->collectCanonicalVariantQuantities($updated);
                $now = now();

                foreach ($qtyByVariant as $variantId => $qty) {
                    $this->inventories->adjustOnHandStock($variantId, $qty);

                    StockMovement::query()->create([
                        'store_id' => $updated->store_id,
                        'variant_id' => $variantId,
                        'order_id' => $updated->id,
                        'actor_id' => $adminId,
                        'delta_on_hand' => $qty,
                        'delta_reserved' => 0,
                        'reason' => 'order_returned_restock',
                        'note' => "Pengembalian stok fisik retur pesanan {$updated->code}: ".trim($reason),
                        'created_at' => $now,
                    ]);
                }
            }

            $hasNonRefundedSibling = Order::query()
                ->where('checkout_id', $updated->checkout_id)
                ->where('status', '!=', OrderStatus::REFUNDED->value)
                ->lockForUpdate()
                ->exists();

            if (! $hasNonRefundedSibling) {
                Payment::query()
                    ->where('checkout_id', $updated->checkout_id)
                    ->where('status', PaymentStatus::PAID->value)
                    ->update(['status' => PaymentStatus::REFUNDED->value]);
            }

            return $updated;
        }, 3);

        return $this->orders->loadDetails($refundedOrder);
    }

    /**
     * Idempotently expire a single order only if it is still PENDING and past its expires_at timestamp.
     * Safe to invoke concurrently with payment confirmation or duplicate scheduler runs.
     */
    public function expireIfStillPending(int $orderId, ?CarbonInterface $asOf = null): bool
    {
        $cutoff = $asOf ?? now();

        return DB::transaction(function () use ($orderId, $cutoff): bool {
            $order = $this->orders->findByIdForUpdate($orderId);
            if ($order === null) {
                return false;
            }

            if ($order->status !== OrderStatus::PENDING) {
                return false;
            }

            if ($order->expires_at === null || $order->expires_at->gt($cutoff)) {
                return false;
            }

            $order->load(['items.addons']);

            $this->applyLockedTransition(
                $order,
                OrderStatus::EXPIRED,
                'system',
                null,
                'Reservasi stok dilepas otomatis karena batas waktu pembayaran berakhir.',
            );

            return true;
        }, 3);
    }

    /**
     * Sweep and expire due PENDING orders in bounded batches.
     */
    public function releaseExpiredOrders(?CarbonInterface $asOf = null, int $batchSize = 100): int
    {
        $cutoff = $asOf ?? now();
        $releasedCount = 0;

        while (true) {
            $expiredIds = $this->orders->findExpiredPendingOrderIds($cutoff, $batchSize);
            if ($expiredIds === []) {
                break;
            }

            $processedInBatch = 0;
            foreach ($expiredIds as $orderId) {
                if ($this->expireIfStillPending($orderId, $cutoff)) {
                    $releasedCount++;
                    $processedInBatch++;
                }
            }

            if ($processedInBatch === 0 || count($expiredIds) < $batchSize) {
                break;
            }
        }

        return $releasedCount;
    }

    /**
     * Aggregate all stock-bearing variant quantities on an order (main items + linked modular addons),
     * sorted strictly by variant_id ASC to prevent InnoDB deadlocks.
     *
     * @return array<int, int>
     */
    public function collectCanonicalVariantQuantities(Order $order): array
    {
        /** @var array<int, int> $qtyByVariant */
        $qtyByVariant = [];

        foreach ($order->items as $item) {
            $qtyByVariant[$item->variant_id] = ($qtyByVariant[$item->variant_id] ?? 0) + $item->qty;

            foreach ($item->addons as $addon) {
                if ($addon->linked_variant_id !== null) {
                    $linkedId = $addon->linked_variant_id;
                    $qtyByVariant[$linkedId] = ($qtyByVariant[$linkedId] ?? 0) + $addon->qty;
                }
            }
        }

        ksort($qtyByVariant, SORT_NUMERIC);

        return $qtyByVariant;
    }

    private function applyLockedTransition(
        Order $order,
        OrderStatus $targetStatus,
        string $actorType,
        ?int $actorId,
        ?string $note,
    ): Order {
        $previousStatus = $order->status;

        if (! $previousStatus->canTransitionTo($targetStatus)) {
            throw new InvalidStateTransitionException($previousStatus, $targetStatus);
        }

        $qtyByVariant = $this->collectCanonicalVariantQuantities($order);
        $now = now();

        if ($targetStatus->releasesReservedStockFrom($previousStatus)) {
            $reason = match ($targetStatus) {
                OrderStatus::EXPIRED => 'order_expired_release',
                OrderStatus::CANCELLED => 'order_cancelled_release',
                OrderStatus::REFUNDED => 'order_refunded_release',
                default => 'order_release',
            };

            foreach ($qtyByVariant as $variantId => $qty) {
                if (! $this->inventories->releaseReservedStock($variantId, $qty)) {
                    throw new RuntimeException(sprintf(
                        'Gagal melepas reservasi stok varian #%d (qty %d) untuk pesanan %s.',
                        $variantId,
                        $qty,
                        $order->code,
                    ));
                }

                StockMovement::query()->create([
                    'store_id' => $order->store_id,
                    'variant_id' => $variantId,
                    'order_id' => $order->id,
                    'actor_id' => $actorId,
                    'delta_on_hand' => 0,
                    'delta_reserved' => -$qty,
                    'reason' => $reason,
                    'note' => $note ?? "Pelepasan reservasi stok pesanan {$order->code}.",
                    'created_at' => $now,
                ]);
            }
        } elseif ($targetStatus->deductsPhysicalStockFrom($previousStatus)) {
            foreach ($qtyByVariant as $variantId => $qty) {
                if (! $this->inventories->deductShippedStock($variantId, $qty)) {
                    throw new RuntimeException(sprintf(
                        'Gagal memotong stok fisik varian #%d (qty %d) saat pengiriman pesanan %s.',
                        $variantId,
                        $qty,
                        $order->code,
                    ));
                }

                StockMovement::query()->create([
                    'store_id' => $order->store_id,
                    'variant_id' => $variantId,
                    'order_id' => $order->id,
                    'actor_id' => $actorId,
                    'delta_on_hand' => -$qty,
                    'delta_reserved' => -$qty,
                    'reason' => 'order_shipped_deduct',
                    'note' => $note ?? "Pemotongan stok fisik pengiriman pesanan {$order->code}.",
                    'created_at' => $now,
                ]);
            }
        }

        $order->status = $targetStatus;
        if ($targetStatus === OrderStatus::SHIPPED && $order->shipped_at === null) {
            $order->shipped_at = $now;
        }
        if ($targetStatus === OrderStatus::COMPLETED && $order->completed_at === null) {
            $order->completed_at = $now;
        }
        $order->save();

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_status' => $previousStatus->value,
            'to_status' => $targetStatus->value,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note,
            'created_at' => $now,
        ]);

        return $order;
    }
}
