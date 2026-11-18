<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Checkout\StoreCheckoutRequest;
use App\Http\Resources\V1\CheckoutResource;
use App\Http\Responses\ApiResponse;
use App\Services\CheckoutService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
    ) {}

    public function store(StoreCheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = $this->checkoutService->checkout(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            idempotencyKey: (string) $data['idempotency_key'],
            payload: $data,
        );

        $responseData = [
            'checkout' => (new CheckoutResource($result->checkout))->resolve($request),
            'idempotent_replay' => $result->replayed,
        ];

        if ($result->guestAccessToken !== null) {
            $responseData['guest_access_token'] = $result->guestAccessToken;
        }

        return ApiResponse::success(
            $responseData,
            $result->replayed
                ? 'Permintaan checkout duplikat dikembalikan dari transaksi sebelumnya.'
                : 'Checkout berhasil dibuat dan stok telah direservasi.',
            $result->replayed ? 200 : 201,
        );
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $rawAccessToken = $this->resolveGuestAccessToken($request);

        $checkout = $this->checkoutService->getAuthorizedCheckout(
            code: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $rawAccessToken,
        );

        return ApiResponse::success(new CheckoutResource($checkout));
    }

    private function resolveGuestAccessToken(Request $request): ?string
    {
        $headerToken = $request->header('X-Guest-Access-Token');
        if (is_string($headerToken) && trim($headerToken) !== '') {
            return trim($headerToken);
        }

        $queryToken = $request->query('access_token');

        return is_string($queryToken) && trim($queryToken) !== '' ? trim($queryToken) : null;
    }
}
