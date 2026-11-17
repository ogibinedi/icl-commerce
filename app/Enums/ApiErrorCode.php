<?php

namespace App\Enums;

enum ApiErrorCode: string
{
    case UNAUTHENTICATED = 'UNAUTHENTICATED';
    case FORBIDDEN = 'FORBIDDEN';
    case NOT_FOUND = 'NOT_FOUND';
    case INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';
    case IDEMPOTENCY_CONFLICT = 'IDEMPOTENCY_CONFLICT';
    case INVALID_STATE_TRANSITION = 'INVALID_STATE_TRANSITION';
    case VALIDATION_ERROR = 'VALIDATION_ERROR';
    case RATE_LIMITED = 'RATE_LIMITED';
    case EXTERNAL_GATEWAY_ERROR = 'EXTERNAL_GATEWAY_ERROR';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';

    public function httpStatus(): int
    {
        return match ($this) {
            self::UNAUTHENTICATED => 401,
            self::FORBIDDEN => 403,
            self::NOT_FOUND => 404,
            self::INSUFFICIENT_STOCK,
            self::IDEMPOTENCY_CONFLICT,
            self::INVALID_STATE_TRANSITION => 409,
            self::VALIDATION_ERROR => 422,
            self::RATE_LIMITED => 429,
            self::EXTERNAL_GATEWAY_ERROR => 502,
            self::INTERNAL_ERROR => 500,
        };
    }
}
