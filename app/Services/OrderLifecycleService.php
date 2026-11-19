<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Checkout;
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
        $lookup = Order::query()->select(['id', 'checkout_id'])->find($orderId);
        if ($lookup === null) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        $order = DB::transaction(function () use ($lookup, $orderId, $targetStatus, $actorType, $actorId, $note): Order {
            Checkout::query()->whereKey($lookup->checkout_id)->lockForUpdate()->first();
            $lockedOrders = Order::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Order $order */
            $order = $lockedOrders->firstWhere('id', $orderId);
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
        $lookup = Order::query()->select(['id', 'checkout_id'])->find($orderId);
        if ($lookup === null) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        $refundedOrder = DB::transaction(function () use ($lookup, $orderId, $adminId, $reason, $restockShippedItems): Order {
            Checkout::query()->whereKey($lookup->checkout_id)->lockForUpdate()->first();
            $lockedOrders = Order::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Order $lockedOrder */
            $lockedOrder = $lockedOrders->firstWhere('id', $orderId);
            if ($lockedOrder === null) {
                abort(404, 'Pesanan tidak ditemukan.');
            }

            $lockedPayments = Payment::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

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

            $hasNonRefundedSibling = $lockedOrders->contains(
                static fn (Order $o): bool => $o->status !== OrderStatus::REFUNDED,
            );

            if (! $hasNonRefundedSibling) {
                foreach ($lockedPayments as $lockedPayment) {
                    if ($lockedPayment->status === PaymentStatus::PAID) {
                        $lockedPayment->status = PaymentStatus::REFUNDED;
                        $lockedPayment->save();
                    }
                }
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
        $lookup = Order::query()->select(['id', 'checkout_id', 'status'])->find($orderId);
        if ($lookup === null || $lookup->status !== OrderStatus::PENDING) {
            return false;
        }

        return DB::transaction(function () use ($lookup, $orderId, $cutoff): bool {
            Checkout::query()->whereKey($lookup->checkout_id)->lockForUpdate()->first();
            $lockedOrders = Order::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Order $order */
            $order = $lockedOrders->firstWhere('id', $orderId);
            if ($order === null || $order->status !== OrderStatus::PENDING) {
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
     * Cancel an AWAITING_VERIFICATION order that exceeded manual_proof_grace_hours since entering verification,
     * releasing its reserved stock and expiring dangling manual transfer payments.
     */
    public function cancelTimedOutVerificationOrder(int $orderId, ?CarbonInterface $asOf = null): bool
    {
        $now = $asOf ?? now();
        $graceHours = max(1, (int) config('commerce.checkout.manual_proof_grace_hours', 24));
        $enteredCutoff = $now->copy()->subHours($graceHours);

        $lookup = Order::query()->select(['id', 'checkout_id', 'status'])->find($orderId);
        if ($lookup === null || $lookup->status !== OrderStatus::AWAITING_VERIFICATION) {
            return false;
        }

        return DB::transaction(function () use ($lookup, $orderId, $enteredCutoff): bool {
            Checkout::query()->whereKey($lookup->checkout_id)->lockForUpdate()->first();
            $lockedOrders = Order::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ?Order $order */
            $order = $lockedOrders->firstWhere('id', $orderId);
            if ($order === null || $order->status !== OrderStatus::AWAITING_VERIFICATION) {
                return false;
            }

            $latestVerificationHistory = OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::AWAITING_VERIFICATION->value)
                ->latest('id')
                ->first();

            $enteredAt = $latestVerificationHistory?->created_at ?? $order->updated_at;
            if ($enteredAt === null || $enteredAt->gt($enteredCutoff)) {
                return false;
            }

            $lockedPayments = Payment::query()
                ->where('checkout_id', $lookup->checkout_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $order->load(['items.addons']);

            $this->applyLockedTransition(
                $order,
                OrderStatus::CANCELLED,
                'system',
                null,
                'Pesanan dibatalkan otomatis karena verifikasi transfer manual melewati batas waktu.',
            );

            $hasOpenOrderForVerification = $lockedOrders->contains(
                static fn (Order $o): bool => in_array($o->status, [
                    OrderStatus::PENDING,
                    OrderStatus::AWAITING_VERIFICATION,
                ], true),
            );

            if (! $hasOpenOrderForVerification) {
                foreach ($lockedPayments as $lockedPayment) {
                    if (
                        $lockedPayment->provider === PaymentProvider::MANUAL_TRANSFER
                        && $lockedPayment->status === PaymentStatus::PENDING
                    ) {
                        $payload = is_array($lockedPayment->payload) ? $lockedPayment->payload : [];
                        $payload['expired_reason'] = 'manual_verification_grace_timeout';
                        $lockedPayment->status = PaymentStatus::EXPIRED;
                        $lockedPayment->payload = $payload;
                        $lockedPayment->save();
                    }
                }
            }

            return true;
        }, 3);
    }

    /**
     * Sweep and release due PENDING orders and timed-out AWAITING_VERIFICATION orders in bounded batches.
     */
    public function releaseExpiredOrders(?CarbonInterface $asOf = null, int $batchSize = 100): int
    {
        $cutoff = $asOf ?? now();
        $graceHours = max(1, (int) config('commerce.checkout.manual_proof_grace_hours', 24));
        $enteredCutoff = $cutoff->copy()->subHours($graceHours);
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

        while (true) {
            $timedOutIds = $this->orders->findTimedOutVerificationOrderIds($enteredCutoff, $batchSize);
            if ($timedOutIds === []) {
                break;
            }

            $processedInBatch = 0;
            foreach ($timedOutIds as $orderId) {
                if ($this->cancelTimedOutVerificationOrder($orderId, $cutoff)) {
                    $releasedCount++;
                    $processedInBatch++;
                }
            }

            if ($processedInBatch === 0 || count($timedOutIds) < $batchSize) {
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
