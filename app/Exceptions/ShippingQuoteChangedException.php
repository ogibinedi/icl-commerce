<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;

class ShippingQuoteChangedException extends DomainException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message = 'Isi keranjang berubah saat checkout diproses. Silakan hitung ulang ongkos kirim dan coba kembali.',
        array $details = [],
    ) {
        parent::__construct(ApiErrorCode::INVALID_STATE_TRANSITION, $message, $details, 409);
    }
}
