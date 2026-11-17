<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;

class InsufficientStockException extends DomainException
{
    /**
     * @param  array<int, array<string, mixed>>  $details
     */
    public function __construct(
        string $message = 'Stok beberapa item tidak mencukupi.',
        array $details = [],
    ) {
        parent::__construct(ApiErrorCode::INSUFFICIENT_STOCK, $message, $details);
    }
}
