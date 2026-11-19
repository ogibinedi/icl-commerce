<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Shipping\CalculateShippingCostRequest;
use App\Http\Requests\Api\V1\Shipping\SearchDestinationRequest;
use App\Http\Resources\V1\ShipmentResource;
use App\Http\Responses\ApiResponse;
use App\Services\CheckoutService;
use App\Services\ShippingService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ShippingController extends Controller
{
    public function __construct(
        private readonly ShippingService $shippingService,
        private readonly CheckoutService $checkoutService,
    ) {}

    public function destinations(SearchDestinationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $destinations = $this->shippingService->searchDestinations(
            query: (string) $data['q'],
            limit: (int) ($data['limit'] ?? 10),
        );

        return ApiResponse::success([
            'query' => (string) $data['q'],
            'destinations' => $destinations,
        ]);
    }

    public function provinces(): JsonResponse
    {
        return ApiResponse::success([
            'driver' => (string) config('services.shipping.driver', 'api_co_id'),
            'provinces' => $this->shippingService->listProvinces(),
        ]);
    }

    public function cities(Request $request): JsonResponse
    {
        $provinceCode = $this->validatedLocationCode(
            $request->query('province_code', $request->query('province')),
            'province_code',
            'Kode provinsi wajib diisi dengan format yang valid.',
        );

        return ApiResponse::success([
            'province_code' => $provinceCode,
            'cities' => $this->shippingService->listCities($provinceCode),
        ]);
    }

    public function districts(Request $request): JsonResponse
    {
        $cityCode = $this->validatedLocationCode(
            $request->query('city_code', $request->query('city')),
            'city_code',
            'Kode kota/kabupaten wajib diisi dengan format yang valid.',
        );

        return ApiResponse::success([
            'city_code' => $cityCode,
            'districts' => $this->shippingService->listDistricts($cityCode),
        ]);
    }

    private function validatedLocationCode(mixed $rawCode, string $field, string $message): string
    {
        $code = is_string($rawCode) || is_int($rawCode) ? trim((string) $rawCode) : '';

        if ($code === '' || strlen($code) > 32 || preg_match('/^[A-Za-z0-9._-]+$/', $code) !== 1) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }

        return $code;
    }

    public function rates(CalculateShippingCostRequest $request): JsonResponse
    {
        $data = $request->validated();
        $couriers = isset($data['couriers']) && is_array($data['couriers']) ? $data['couriers'] : [];

        if (isset($data['store_id'])) {
            $quote = $this->shippingService->quoteForExplicitStore(
                storeId: (int) $data['store_id'],
                destinationCode: (string) $data['destination_code'],
                weightGrams: (int) $data['weight_grams'],
                couriers: $couriers,
            );

            return ApiResponse::success($quote);
        }

        $quote = $this->shippingService->quoteForActorCart(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            destinationCode: (string) $data['destination_code'],
            couriers: $couriers,
        );

        return ApiResponse::success($quote);
    }

    public function trackOrder(Request $request, string $code): JsonResponse
    {
        $order = $this->checkoutService->getAuthorizedOrder(
            code: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: GuestToken::accessTokenFromRequest($request),
        );

        $result = $this->shippingService->trackOrderShipment($order);

        return ApiResponse::success([
            'order_code' => $result['order']->code,
            'order_status' => $result['order']->status->value,
            'shipped_at' => $result['order']->shipped_at?->utc()->toIso8601ZuluString(),
            'delivered_at' => $result['order']->delivered_at?->utc()->toIso8601ZuluString(),
            'courier_snapshot' => $result['order']->courier_snapshot,
            'shipment' => $result['shipment'] !== null
                ? (new ShipmentResource($result['shipment']))->resolve($request)
                : null,
            'tracking' => $result['tracking'],
        ]);
    }
}
