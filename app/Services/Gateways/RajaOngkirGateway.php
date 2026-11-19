<?php

namespace App\Services\Gateways;

use App\Exceptions\ExternalGatewayException;
use App\Services\Contracts\ShippingGatewayInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class RajaOngkirGateway implements ShippingGatewayInterface
{
    /**
     * @return list<array{
     *     id: string,
     *     label: string,
     *     province_name: string,
     *     city_name: string,
     *     district_name: string,
     *     subdistrict_name: string,
     *     zip_code: string
     * }>
     */
    public function searchDestinations(string $query, int $limit = 10, int $offset = 0): array
    {
        $apiKey = $this->resolveApiKey();
        $endpoint = $this->endpoint('/destination/domestic-destination');
        [$connectTimeout, $timeout] = $this->timeouts();

        try {
            $response = Http::withHeaders(['key' => $apiKey])
                ->acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($endpoint, [
                    'search' => trim($query),
                    'limit' => max(1, $limit),
                    'offset' => max(0, $offset),
                ]);
        } catch (ConnectionException $e) {
            throw new ExternalGatewayException(
                'Tidak dapat terhubung ke layanan pencarian tujuan pengiriman.',
                ['provider' => 'rajaongkir'],
                $e,
            );
        }

        $body = $this->parseSuccessfulResponse($response, 'pencarian tujuan pengiriman', allowEmptyData: true);
        $rows = is_array($body['data'] ?? null) ? $body['data'] : [];

        $results = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = trim((string) ($row['id'] ?? $row['destination_id'] ?? ''));
            if ($id === '') {
                continue;
            }

            $province = trim((string) ($row['province_name'] ?? ''));
            $city = trim((string) ($row['city_name'] ?? ''));
            $district = trim((string) ($row['district_name'] ?? ''));
            $subdistrict = trim((string) ($row['subdistrict_name'] ?? ''));
            $zipCode = trim((string) ($row['zip_code'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                $labelParts = array_values(array_filter(
                    [$subdistrict, $district, $city, $province, $zipCode],
                    static fn (string $part): bool => $part !== '',
                ));
                $label = implode(', ', $labelParts);
            }

            $results[] = [
                'id' => $id,
                'label' => $label,
                'province_name' => $province,
                'city_name' => $city,
                'district_name' => $district,
                'subdistrict_name' => $subdistrict,
                'zip_code' => $zipCode,
            ];
        }

        return $results;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listProvinces(): array
    {
        return [];
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listCities(string $provinceCode): array
    {
        return [];
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listDistricts(string $cityCode): array
    {
        return [];
    }

    /**
     * @param  list<string>  $couriers
     * @return list<array{
     *     courier: string,
     *     courier_name: string,
     *     service: string,
     *     description: string,
     *     cost: int,
     *     etd_days: string
     * }>
     */
    public function calculateDomesticCost(
        string $originCode,
        string $destinationCode,
        int $weightGrams,
        array $couriers,
    ): array {
        $apiKey = $this->resolveApiKey();
        $endpoint = $this->endpoint('/calculate/domestic-cost');
        [$connectTimeout, $timeout] = $this->timeouts();

        $normalizedCouriers = array_values(array_unique(array_filter(array_map(
            static fn (string $courier): string => strtolower(trim($courier)),
            $couriers,
        ))));

        try {
            $response = Http::withHeaders(['key' => $apiKey])
                ->acceptJson()
                ->asForm()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, [
                    'origin' => trim($originCode),
                    'destination' => trim($destinationCode),
                    'weight' => max(1, $weightGrams),
                    'courier' => implode(':', $normalizedCouriers),
                    'price' => 'lowest',
                ]);
        } catch (ConnectionException $e) {
            throw new ExternalGatewayException(
                'Tidak dapat terhubung ke layanan kalkulasi ongkos kirim.',
                ['provider' => 'rajaongkir'],
                $e,
            );
        }

        $body = $this->parseSuccessfulResponse($response, 'kalkulasi ongkos kirim', allowEmptyData: true);
        $rows = is_array($body['data'] ?? null) ? $body['data'] : [];

        $options = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $courierCode = strtolower(trim((string) ($row['code'] ?? $row['courier'] ?? '')));
            $service = trim((string) ($row['service'] ?? ''));
            $cost = (int) ($row['cost'] ?? 0);

            if ($courierCode === '' || $service === '' || $cost < 0) {
                continue;
            }

            $options[] = [
                'courier' => $courierCode,
                'courier_name' => trim((string) ($row['name'] ?? strtoupper($courierCode))),
                'service' => $service,
                'description' => trim((string) ($row['description'] ?? '')),
                'cost' => $cost,
                'etd_days' => trim((string) ($row['etd'] ?? $row['etd_days'] ?? '')),
            ];
        }

        usort($options, static function (array $left, array $right): int {
            if ($left['cost'] !== $right['cost']) {
                return $left['cost'] <=> $right['cost'];
            }

            $courierCmp = strcmp($left['courier'], $right['courier']);
            if ($courierCmp !== 0) {
                return $courierCmp;
            }

            return strcmp($left['service'], $right['service']);
        });

        return $options;
    }

    /**
     * @return array{
     *     delivered: bool,
     *     status: string,
     *     waybill_number: string,
     *     courier: string,
     *     service_code: ?string,
     *     receiver_name: ?string,
     *     delivered_at: ?string,
     *     manifests: list<array{
     *         manifest_description: string,
     *         manifest_date: string,
     *         manifest_time: string,
     *         city_name: string
     *     }>,
     *     raw_payload: array<string, mixed>
     * }
     */
    public function trackWaybill(
        string $courier,
        string $trackingNumber,
        ?string $lastPhoneDigits = null,
    ): array {
        $apiKey = $this->resolveApiKey();
        $endpoint = $this->endpoint('/track/waybill');
        [$connectTimeout, $timeout] = $this->timeouts();

        $payload = [
            'awb' => trim($trackingNumber),
            'courier' => strtolower(trim($courier)),
        ];

        if ($lastPhoneDigits !== null && trim($lastPhoneDigits) !== '') {
            $payload['last_phone_number'] = trim($lastPhoneDigits);
        }

        try {
            $response = Http::withHeaders(['key' => $apiKey])
                ->acceptJson()
                ->asForm()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            throw new ExternalGatewayException(
                'Tidak dapat terhubung ke layanan pelacakan resi pengiriman.',
                ['provider' => 'rajaongkir'],
                $e,
            );
        }

        $body = $this->parseSuccessfulResponse($response, 'pelacakan resi pengiriman');
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
        $deliveryStatus = is_array($data['delivery_status'] ?? null) ? $data['delivery_status'] : [];

        $statusText = trim((string) (
            $deliveryStatus['status']
            ?? $summary['status']
            ?? ($data['delivered'] ?? false ? 'DELIVERED' : 'ON_PROCESS')
        ));
        $delivered = (bool) ($data['delivered'] ?? false)
            || strtoupper($statusText) === 'DELIVERED';

        $podDate = trim((string) ($deliveryStatus['pod_date'] ?? ''));
        $podTime = trim((string) ($deliveryStatus['pod_time'] ?? ''));
        $deliveredAt = null;
        if ($delivered && $podDate !== '') {
            $deliveredAt = $podTime !== '' ? $podDate.' '.$podTime : $podDate;
        }

        $rawManifests = is_array($data['manifest'] ?? null) ? $data['manifest'] : [];
        $manifests = [];
        foreach ($rawManifests as $item) {
            if (! is_array($item)) {
                continue;
            }

            $manifests[] = [
                'manifest_description' => trim((string) ($item['manifest_description'] ?? '')),
                'manifest_date' => trim((string) ($item['manifest_date'] ?? '')),
                'manifest_time' => trim((string) ($item['manifest_time'] ?? '')),
                'city_name' => trim((string) ($item['city_name'] ?? '')),
            ];
        }

        $receiverName = trim((string) ($deliveryStatus['pod_receiver'] ?? $summary['receiver_name'] ?? ''));
        $serviceCode = trim((string) ($summary['service_code'] ?? ''));

        return [
            'delivered' => $delivered,
            'status' => $statusText !== '' ? $statusText : ($delivered ? 'DELIVERED' : 'ON_PROCESS'),
            'waybill_number' => trim((string) ($summary['waybill_number'] ?? $trackingNumber)),
            'courier' => strtolower(trim((string) ($summary['courier_code'] ?? $courier))),
            'service_code' => $serviceCode !== '' ? $serviceCode : null,
            'receiver_name' => $receiverName !== '' ? $receiverName : null,
            'delivered_at' => $deliveredAt,
            'manifests' => $manifests,
            'raw_payload' => $body,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSuccessfulResponse(
        Response $response,
        string $operationLabel,
        bool $allowEmptyData = false,
    ): array {
        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            $metaMessage = is_array($body) && is_array($body['meta'] ?? null)
                ? ($body['meta']['message'] ?? null)
                : null;

            throw new ExternalGatewayException(
                "Gateway pengiriman menolak permintaan {$operationLabel}.",
                [
                    'provider' => 'rajaongkir',
                    'gateway_status' => $response->status(),
                    'gateway_message' => is_string($metaMessage) ? $metaMessage : null,
                ],
            );
        }

        $metaStatus = is_array($body['meta'] ?? null) ? ($body['meta']['status'] ?? null) : null;
        if (is_string($metaStatus) && strtolower($metaStatus) === 'error') {
            $metaCode = $body['meta']['code'] ?? 400;
            $metaMessage = $body['meta']['message'] ?? null;

            if ($allowEmptyData && (int) $metaCode === 404) {
                return ['data' => []];
            }

            throw new ExternalGatewayException(
                "Layanan pengiriman mengembalikan error pada {$operationLabel}.",
                [
                    'provider' => 'rajaongkir',
                    'gateway_status' => (int) $metaCode,
                    'gateway_message' => is_string($metaMessage) ? $metaMessage : null,
                ],
            );
        }

        return $body;
    }

    private function resolveApiKey(): string
    {
        $apiKey = trim((string) config('services.rajaongkir.api_key', ''));
        if ($apiKey === '') {
            throw new ExternalGatewayException(
                'Konfigurasi API key RajaOngkir belum diatur.',
                ['provider' => 'rajaongkir'],
            );
        }

        return $apiKey;
    }

    private function endpoint(string $path): string
    {
        $baseUrl = rtrim(trim((string) config('services.rajaongkir.base_url', 'https://rajaongkir.komerce.id/api/v1')), '/');

        return $baseUrl.'/'.ltrim($path, '/');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function timeouts(): array
    {
        $connectTimeout = max(1, (int) config('services.rajaongkir.connect_timeout_seconds', 5));
        $timeout = max($connectTimeout, (int) config('services.rajaongkir.timeout_seconds', 10));

        return [$connectTimeout, $timeout];
    }
}
