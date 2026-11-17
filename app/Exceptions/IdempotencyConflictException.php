<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;

class IdempotencyConflictException extends DomainException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message = 'Kunci idempotency sudah dipakai untuk payload transaksi berbeda.',
        array $details = [],
    ) {
        parent::__construct(ApiErrorCode::IDEMPOTENCY_CONFLICT, $message, $details);
    }
}
