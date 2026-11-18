<?php

namespace App\Support;

use App\Models\Checkout;

final readonly class CheckoutResult
{
    public function __construct(
        public Checkout $checkout,
        public bool $replayed = false,
        public ?string $guestAccessToken = null,
    ) {}
}
