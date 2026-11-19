<?php

namespace App\Services\Contracts;

interface PaymentGatewayInterface
{
    /**
     * Create a Midtrans Snap payment session and return its token & redirect URL.
     *
     * @param  array<string, mixed>  $transactionPayload
     * @return array{snap_token: string, redirect_url: string, raw_response: array<string, mixed>}
     */
    public function createSnapTransaction(array $transactionPayload): array;

    /**
     * Verify a webhook notification signature using constant-time SHA-512 comparison.
     */
    public function verifyWebhookSignature(
        string $externalOrderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool;
}
