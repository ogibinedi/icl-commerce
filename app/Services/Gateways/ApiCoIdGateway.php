<?php

namespace App\Services\Gateways;

use App\Exceptions\ExternalGatewayException;
use App\Services\Contracts\ShippingGatewayInterface;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class ApiCoIdGateway implements ShippingGatewayInterface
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
        $normalizedQuery = trim($query);
        $boundedLimit = max(1, $limit);
        $page = $offset > 0 ? intdiv($offset, 100) + 1 : 1;

        $body = $this->get('/regional/indonesia/districts', [
            'name' => $normalizedQuery,
            'page' => $page,
        ], allowNotFoundEmpty: true);

        $rows = is_array($body['data'] ?? null) ? $body['data'] : [];

        if ($rows === []) {
            $regencyBody = $this->get('/regional/indonesia/regencies', [
                'name' => $normalizedQuery,
                'page' => 1,
            ], allowNotFoundEmpty: true);

            $regencyRows = is_array($regencyBody['data'] ?? null) ? $regencyBody['data'] : [];
            $firstRegency = is_array($regencyRows[0] ?? null) ? $regencyRows[0] : null;
            $regencyCode = $firstRegency !== null ? trim((string) ($firstRegency['code'] ?? '')) : '';

            if ($regencyCode !== '') {
                $byRegencyBody = $this->get("/regional/indonesia/regencies/{$regencyCode}/districts", [
                    'page' => 1,
                ], allowNotFoundEmpty: true);

                $rows = is_array($byRegencyBody['data'] ?? null) ? $byRegencyBody['data'] : [];
            }
        }

        $results = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $code = trim((string) ($row['code'] ?? ''));
            $district = $this->formatPlaceName((string) ($row['name'] ?? ''));

            if ($code === '' || $district === '') {
                continue;
            }

            $city = $this->formatPlaceName((string) ($row['regency'] ?? ''));
            $province = $this->formatPlaceName((string) ($row['province'] ?? ''));

            $labelParts = array_values(array_filter(
                [$district, $city, $province],
                static fn (string $part): bool => $part !== '',
            ));

            $results[] = [
                'id' => $code,
                'label' => implode(', ', $labelParts),
                'province_name' => $province,
                'city_name' => $city,
                'district_name' => $district,
                'subdistrict_name' => '',
                'zip_code' => '',
            ];

            if (count($results) >= $boundedLimit) {
                break;
            }
        }

        return $results;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listProvinces(): array
    {
        $body = $this->get('/courier/v1/locations/provinces');

        return $this->mapLocationList(is_array($body['data'] ?? null) ? $body['data'] : []);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listCities(string $provinceCode): array
    {
        $trimmed = trim($provinceCode);
        if ($trimmed === '') {
            return [];
        }

        $body = $this->get('/courier/v1/locations/cities', [
            'province' => $trimmed,
        ]);

        return $this->mapLocationList(is_array($body['data'] ?? null) ? $body['data'] : []);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listDistricts(string $cityCode): array
    {
        $trimmed = trim($cityCode);
        if ($trimmed === '') {
            return [];
        }

        $body = $this->get('/courier/v1/locations/districts', [
            'city' => $trimmed,
        ]);

        return $this->mapLocationList(is_array($body['data'] ?? null) ? $body['data'] : []);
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
        $effectiveOrigin = $this->resolveOriginDistrictCode($originCode);
        $weightValue = $this->formatWeightParameter($weightGrams);

        $body = $this->get('/courier/v2/rates', [
            'origin_district_code' => $effectiveOrigin,
            'destination_district_code' => trim($destinationCode),
            'weight' => $weightValue,
        ]);

        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        $rows = is_array($data['rates'] ?? null) ? $data['rates'] : [];

        $normalizedFilter = array_values(array_unique(array_filter(array_map(
            static fn (string $courier): string => strtolower(trim($courier)),
            $couriers,
        ))));

        $options = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $courierCode = strtolower(trim((string) ($row['courier_code'] ?? $row['courier'] ?? '')));
            $service = trim((string) ($row['service_code'] ?? $row['service'] ?? ''));
            $rawCost = $row['total_price'] ?? ((int) ($row['price'] ?? 0) + (int) ($row['handling_fee'] ?? 0));
            $cost = (int) $rawCost;

            if ($courierCode === '' || $service === '' || $cost < 0) {
                continue;
            }

            if ($normalizedFilter !== [] && ! in_array($courierCode, $normalizedFilter, true)) {
                continue;
            }

            $rawEtd = trim((string) ($row['etd'] ?? $row['estimated_days'] ?? ''));
            $normalizedEtd = trim((string) preg_replace('/\s*(hari|days?)$/i', '', $rawEtd));
            $description = trim((string) ($row['service_name'] ?? $row['description'] ?? ''));

            $options[] = [
                'courier' => $courierCode,
                'courier_name' => trim((string) ($row['courier_name'] ?? strtoupper($courierCode))),
                'service' => $service,
                'description' => $description,
                'cost' => $cost,
                'etd_days' => $normalizedEtd,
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
        $encodedResi = rawurlencode(trim($trackingNumber));
        $body = $this->get("/courier/v1/orders/track/{$encodedResi}");
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];

        $statusText = trim((string) ($data['status'] ?? 'shipping'));
        $delivered = in_array(strtolower($statusText), ['delivered', 'completed'], true);

        $rawHistory = is_array($data['history'] ?? null) ? $data['history'] : [];
        $manifests = [];
        $deliveredAt = null;

        foreach ($rawHistory as $item) {
            if (! is_array($item)) {
                continue;
            }

            $occurredAt = trim((string) ($item['occurred_at'] ?? ''));
            [$manifestDate, $manifestTime] = $this->splitTimestamp($occurredAt);
            $itemStatus = strtolower(trim((string) ($item['status'] ?? '')));

            if ($delivered && $itemStatus === 'delivered' && $occurredAt !== '') {
                $deliveredAt = $occurredAt;
            }

            $manifests[] = [
                'manifest_description' => trim((string) ($item['message'] ?? $item['status'] ?? '')),
                'manifest_date' => $manifestDate,
                'manifest_time' => $manifestTime,
                'city_name' => trim((string) ($item['location'] ?? '')),
            ];
        }

        if ($delivered && $deliveredAt === null && is_string($data['delivered_at'] ?? null)) {
            $deliveredAt = trim((string) $data['delivered_at']);
        }

        $receiverName = trim((string) ($data['receiver_name'] ?? ''));
        $serviceCode = trim((string) ($data['service_code'] ?? ''));

        return [
            'delivered' => $delivered,
            'status' => strtoupper($statusText !== '' ? $statusText : 'ON_PROCESS'),
            'waybill_number' => trim((string) ($data['resi'] ?? $trackingNumber)),
            'courier' => strtolower(trim((string) ($data['courier_code'] ?? $courier))),
            'service_code' => $serviceCode !== '' ? $serviceCode : null,
            'receiver_name' => $receiverName !== '' ? $receiverName : null,
            'delivered_at' => $deliveredAt,
            'manifests' => $manifests,
            'raw_payload' => $body,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = [], bool $allowNotFoundEmpty = false): array
    {
        $apiKey = $this->resolveApiKey();
        $endpoint = $this->endpoint($path);
        [$connectTimeout, $timeout] = $this->timeouts();

        try {
            $response = Http::withHeaders(['x-api-co-id' => $apiKey])
                ->acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($endpoint, $query);
        } catch (ConnectionException $e) {
            throw new ExternalGatewayException(
                'Tidak dapat terhubung ke layanan pengiriman api.co.id.',
                ['provider' => 'api_co_id'],
                $e,
            );
        }

        if ($allowNotFoundEmpty && $response->status() === 404) {
            return ['is_success' => true, 'data' => []];
        }

        return $this->parseResponse($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseResponse(Response $response): array
    {
        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ($body['is_success'] ?? true) === false) {
            $gatewayMessage = is_array($body) && is_string($body['message'] ?? null)
                ? $body['message']
                : null;
            $gatewayError = is_array($body) && is_string($body['error'] ?? null)
                ? $body['error']
                : null;

            $message = $response->status() === 429 || $gatewayError === 'quota_exceeded'
                ? 'Kuota permintaan layanan pengiriman api.co.id telah mencapai batas bulanan.'
                : 'Layanan pengiriman api.co.id menolak permintaan.';

            throw new ExternalGatewayException(
                $message,
                [
                    'provider' => 'api_co_id',
                    'gateway_status' => $response->status(),
                    'gateway_error' => $gatewayError,
                    'gateway_message' => $gatewayMessage,
                ],
            );
        }

        return $body;
    }

    private function resolveOriginDistrictCode(string $originCode): string
    {
        $trimmed = trim($originCode);
        if (preg_match('/^\d{6,10}$/', $trimmed) === 1) {
            return $trimmed;
        }

        $fallback = config('services.api_co_id.default_origin_district_code');
        if (is_string($fallback) && trim($fallback) !== '') {
            return trim($fallback);
        }

        return $trimmed;
    }

    private function formatWeightParameter(int $weightGrams): int|float
    {
        $effectiveGrams = max(1, $weightGrams);
        $unit = strtolower(trim((string) config('services.api_co_id.weight_unit', 'kg')));

        if ($unit === 'gram' || $unit === 'g' || $unit === 'grams') {
            return $effectiveGrams;
        }

        return max(0.1, round($effectiveGrams / 1000, 2));
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return list<array{code: string, name: string}>
     */
    private function mapLocationList(array $rows): array
    {
        $items = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $code = trim((string) ($row['code'] ?? ''));
            $name = $this->formatPlaceName((string) ($row['name'] ?? ''));

            if ($code !== '' && $name !== '') {
                $items[] = [
                    'code' => $code,
                    'name' => $name,
                ];
            }
        }

        return $items;
    }

    private function formatPlaceName(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        if ($trimmed === mb_strtoupper($trimmed, 'UTF-8')) {
            return mb_convert_case($trimmed, MB_CASE_TITLE, 'UTF-8');
        }

        return $trimmed;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitTimestamp(string $raw): array
    {
        if ($raw === '') {
            return ['', ''];
        }

        try {
            $dt = CarbonImmutable::parse($raw);

            return [$dt->format('Y-m-d'), $dt->format('H:i')];
        } catch (Throwable) {
            return [$raw, ''];
        }
    }

    private function resolveApiKey(): string
    {
        $apiKey = trim((string) config('services.api_co_id.api_key', ''));
        if ($apiKey === '') {
            throw new ExternalGatewayException(
                'Konfigurasi API key api.co.id belum diatur.',
                ['provider' => 'api_co_id'],
            );
        }

        return $apiKey;
    }

    private function endpoint(string $path): string
    {
        $baseUrl = rtrim(trim((string) config('services.api_co_id.base_url', 'https://use.api.co.id')), '/');

        return $baseUrl.'/'.ltrim($path, '/');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function timeouts(): array
    {
        $connectTimeout = max(1, (int) config('services.api_co_id.connect_timeout_seconds', 5));
        $timeout = max($connectTimeout, (int) config('services.api_co_id.timeout_seconds', 10));

        return [$connectTimeout, $timeout];
    }
}
