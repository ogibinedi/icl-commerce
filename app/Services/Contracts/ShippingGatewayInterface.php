<?php

namespace App\Services\Contracts;

interface ShippingGatewayInterface
{
    /**
     * Search domestic shipping destinations by keyword.
     *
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
    public function searchDestinations(string $query, int $limit = 10, int $offset = 0): array;

    /**
     * List shipping provinces if supported by the gateway.
     *
     * @return list<array{code: string, name: string}>
     */
    public function listProvinces(): array;

    /**
     * List shipping cities/regencies for a province code.
     *
     * @return list<array{code: string, name: string}>
     */
    public function listCities(string $provinceCode): array;

    /**
     * List shipping districts for a city/regency code.
     *
     * @return list<array{code: string, name: string}>
     */
    public function listDistricts(string $cityCode): array;

    /**
     * Calculate domestic courier costs between origin and destination codes.
     *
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
    ): array;

    /**
     * Track shipment waybill status via courier gateway.
     *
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
    ): array;
}
