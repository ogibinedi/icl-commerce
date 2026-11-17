<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use Throwable;

class ExternalGatewayException extends DomainException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message = 'Layanan eksternal sedang mengalami gangguan. Silakan coba lagi.',
        array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(ApiErrorCode::EXTERNAL_GATEWAY_ERROR, $message, $details, null, $previous);
    }
}
