<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Cart\AddCartItemRequest;
use App\Http\Requests\Api\V1\Cart\UpdateCartItemRequest;
use App\Http\Resources\V1\CartResource;
use App\Http\Responses\ApiResponse;
use App\Services\CartService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $cart = $this->cartService->getCart(
            $request->user(),
            GuestToken::hashFromRequest($request),
        );

        return ApiResponse::success(
            $cart !== null ? new CartResource($cart) : CartResource::emptyPayload(),
        );
    }

    public function storeItem(AddCartItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        $cart = $this->cartService->addItem(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            variantId: (int) $data['variant_id'],
            qty: (int) $data['qty'],
            addonOptionIds: $data['addon_option_ids'] ?? [],
            note: $data['note'] ?? null,
        );

        return ApiResponse::created(
            new CartResource($cart),
            'Item berhasil ditambahkan ke keranjang.',
        );
    }

    public function updateItem(UpdateCartItemRequest $request, int $cartItemId): JsonResponse
    {
        $data = $request->validated();

        $cart = $this->cartService->updateItem(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            cartItemId: $cartItemId,
            qty: (int) $data['qty'],
            hasNote: array_key_exists('note', $data),
            note: $data['note'] ?? null,
        );

        return ApiResponse::success(
            new CartResource($cart),
            'Keranjang berhasil diperbarui.',
        );
    }

    public function destroyItem(Request $request, int $cartItemId): JsonResponse
    {
        $cart = $this->cartService->removeItem(
            $request->user(),
            GuestToken::hashFromRequest($request),
            $cartItemId,
        );

        return ApiResponse::success(
            $cart !== null ? new CartResource($cart) : CartResource::emptyPayload(),
            'Item berhasil dihapus dari keranjang.',
        );
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $this->cartService->clearCart(
            $request->user(),
            GuestToken::hashFromRequest($request),
        );

        return ApiResponse::success(
            $cart !== null ? new CartResource($cart) : CartResource::emptyPayload(),
            'Keranjang berhasil dikosongkan.',
        );
    }
}
