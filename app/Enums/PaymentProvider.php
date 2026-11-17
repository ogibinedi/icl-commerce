<?php

namespace App\Enums;

enum PaymentProvider: string
{
    case MIDTRANS = 'midtrans';
    case MANUAL_TRANSFER = 'manual_transfer';

    public function label(): string
    {
        return match ($this) {
            self::MIDTRANS => 'Midtrans Snap',
            self::MANUAL_TRANSFER => 'Transfer Bank Manual',
        };
    }
}
