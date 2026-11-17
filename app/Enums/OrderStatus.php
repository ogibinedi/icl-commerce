<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case AWAITING_VERIFICATION = 'awaiting_verification';
    case PAID = 'paid';
    case PACKED = 'packed';
    case SHIPPED = 'shipped';
    case COMPLETED = 'completed';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDING => [
                self::AWAITING_VERIFICATION,
                self::PAID,
                self::EXPIRED,
                self::CANCELLED,
            ],
            self::AWAITING_VERIFICATION => [
                self::PAID,
                self::PENDING,
                self::CANCELLED,
            ],
            self::PAID => [
                self::PACKED,
                self::CANCELLED,
                self::REFUNDED,
            ],
            self::PACKED => [
                self::SHIPPED,
                self::CANCELLED,
                self::REFUNDED,
            ],
            self::SHIPPED => [
                self::COMPLETED,
                self::REFUNDED,
            ],
            self::COMPLETED,
            self::EXPIRED,
            self::CANCELLED,
            self::REFUNDED => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Indicates whether transitioning from $previous into $this status
     * must release previously reserved inventory back to available stock.
     */
    public function releasesReservedStockFrom(self $previous): bool
    {
        if (! $previous->canTransitionTo($this)) {
            return false;
        }

        if (in_array($this, [self::EXPIRED, self::CANCELLED], true)) {
            return true;
        }

        // Only release automatically when refunded prior to physical dispatch.
        return $this === self::REFUNDED
            && in_array($previous, [self::PAID, self::PACKED], true);
    }

    /**
     * Indicates whether transitioning from $previous into $this status
     * physically removes reserved stock from the warehouse.
     */
    public function deductsPhysicalStockFrom(self $previous): bool
    {
        return $previous === self::PACKED && $this === self::SHIPPED;
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Menunggu Pembayaran',
            self::AWAITING_VERIFICATION => 'Menunggu Verifikasi',
            self::PAID => 'Sudah Dibayar',
            self::PACKED => 'Sedang Dikemas',
            self::SHIPPED => 'Dikirim',
            self::COMPLETED => 'Selesai',
            self::EXPIRED => 'Kedaluwarsa',
            self::CANCELLED => 'Dibatalkan',
            self::REFUNDED => 'Dana Dikembalikan',
        };
    }
}
