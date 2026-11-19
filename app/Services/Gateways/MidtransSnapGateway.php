<?php

namespace App\Services\Gateways;

use App\Exceptions\ExternalGatewayException;
use App\Services\Contracts\PaymentGatewayInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MidtransSnapGateway implements PaymentGatewayInterface
{
    /**
     * @param  array<string, mixed>  $transactionPayload
     * @return array{snap_token: string, redirect_url: string, raw_response: array<string, mixed>}
     */
    public function createSnapTransaction(array $transactionPayload): array
    {
        $serverKey = trim((string) config('services.midtrans.server_key', ''));
        if ($serverKey === '') {
            throw new ExternalGatewayException(
                'Konfigurasi server key Midtrans belum diatur.',
                ['provider' => 'midtrans'],
            );
        }

        $endpoint = $this->snapTransactionsEndpoint();
        $connectTimeout = max(1, (int) config('services.midtrans.connect_timeout_seconds', 5));
        $timeout = max($connectTimeout, (int) config('services.midtrans.timeout_seconds', 15));

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->asJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, $transactionPayload);
        } catch (ConnectionException $e) {
            throw new ExternalGatewayException(
                'Tidak dapat terhubung ke layanan pembayaran Midtrans.',
                ['provider' => 'midtrans'],
                $e,
            );
        }

        if (! $response->successful()) {
            $errorBody = $response->json();

            throw new ExternalGatewayException(
                'Midtrans menolak permintaan pembuatan sesi pembayaran.',
                [
                    'provider' => 'midtrans',
                    'gateway_status' => $response->status(),
                    'gateway_messages' => is_array($errorBody) ? ($errorBody['error_messages'] ?? []) : [],
                ],
            );
        }

        $body = $response->json();
        $snapToken = is_array($body) && is_string($body['token'] ?? null) ? trim($body['token']) : '';
        $redirectUrl = is_array($body) && is_string($body['redirect_url'] ?? null) ? trim($body['redirect_url']) : '';

        if ($snapToken === '' || $redirectUrl === '') {
            throw new ExternalGatewayException(
                'Respons Midtrans tidak memuat token pembayaran yang valid.',
                ['provider' => 'midtrans'],
            );
        }

        return [
            'snap_token' => $snapToken,
            'redirect_url' => $redirectUrl,
            'raw_response' => $body,
        ];
    }

    public function verifyWebhookSignature(
        string $externalOrderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool {
        $serverKey = trim((string) config('services.midtrans.server_key', ''));
        $provided = strtolower(trim($signatureKey));

        if ($serverKey === '' || $provided === '') {
            return false;
        }

        $expected = hash('sha512', $externalOrderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $provided);
    }

    private function snapTransactionsEndpoint(): string
    {
        $configuredBase = config('services.midtrans.snap_base_url');
        if (is_string($configuredBase) && trim($configuredBase) !== '') {
            return rtrim(trim($configuredBase), '/').'/snap/v1/transactions';
        }

        $isProduction = (bool) config('services.midtrans.is_production', false);
        $base = $isProduction
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        return $base.'/snap/v1/transactions';
    }
}
