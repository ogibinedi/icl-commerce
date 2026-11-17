<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use RuntimeException;
use Throwable;

abstract class DomainException extends RuntimeException
{
    /**
     * @param  array<int|string, mixed>  $details
     */
    public function __construct(
        public readonly ApiErrorCode $errorCode,
        string $message,
        public readonly array $details = [],
        ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message,
            $httpStatus ?? $errorCode->httpStatus(),
            $previous,
        );
    }

    public function httpStatus(): int
    {
        return $this->getCode() > 0 ? $this->getCode() : $this->errorCode->httpStatus();
    }
}
