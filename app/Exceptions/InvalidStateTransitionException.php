<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;

class InvalidStateTransitionException extends DomainException
{
    public function __construct(OrderStatus $from, OrderStatus $to)
    {
        parent::__construct(
            ApiErrorCode::INVALID_STATE_TRANSITION,
            sprintf('Transisi status dari %s ke %s tidak diizinkan.', $from->value, $to->value),
            [
                'from' => $from->value,
                'to' => $to->value,
            ],
        );
    }
}
