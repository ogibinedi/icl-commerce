<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Wishlist\ToggleWishlistRequest;
use App\Http\Resources\V1\WishlistProductResource;
use App\Http\Responses\ApiResponse;
use App\Services\WishlistService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $products = $this->wishlistService->listProducts(
            $request->user(),
            GuestToken::hashFromRequest($request),
        );

        $items = WishlistProductResource::collection($products)->resolve($request);
        $productIds = $products->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'product_ids' => $productIds,
            'count' => count($productIds),
        ]);
    }

    public function toggle(ToggleWishlistRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = $this->wishlistService->toggleProduct(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            productId: (int) $data['product_id'],
        );

        return ApiResponse::success(
            [
                'wishlisted' => $result['wishlisted'],
                'product_ids' => $result['product_ids'],
                'count' => count($result['product_ids']),
            ],
            $result['wishlisted']
                ? 'Produk disimpan ke wishlist.'
                : 'Produk dihapus dari wishlist.',
        );
    }

    public function store(ToggleWishlistRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = $this->wishlistService->addProduct(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            productId: (int) $data['product_id'],
        );

        return ApiResponse::success(
            [
                'wishlisted' => true,
                'product_ids' => $result['product_ids'],
                'count' => count($result['product_ids']),
            ],
            'Produk disimpan ke wishlist.',
            201,
        );
    }

    public function destroy(Request $request, int $productId): JsonResponse
    {
        $result = $this->wishlistService->removeProduct(
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            productId: $productId,
        );

        return ApiResponse::success(
            [
                'wishlisted' => false,
                'product_ids' => $result['product_ids'],
                'count' => count($result['product_ids']),
            ],
            'Produk dihapus dari wishlist.',
        );
    }
}
