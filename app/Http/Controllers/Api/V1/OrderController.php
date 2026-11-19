<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Order\CancelOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Http\Responses\ApiResponse;
use App\Services\CheckoutService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && $rawStatus !== ''
            ? OrderStatus::tryFrom(strtolower(trim($rawStatus)))
            : null;
        $perPage = (int) $request->integer('per_page', 15);
        $orders = $this->checkoutService->paginateUserOrders($request->user(), $status, $perPage);

        return ApiResponse::paginated(OrderResource::collection($orders));
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $order = $this->checkoutService->getAuthorizedOrder(
            code: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $this->resolveGuestAccessToken($request),
        );

        return ApiResponse::success(new OrderResource($order));
    }

    public function cancel(CancelOrderRequest $request, string $code): JsonResponse
    {
        $data = $request->validated();

        $order = $this->checkoutService->cancelPendingOrderByBuyer(
            code: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: $this->resolveGuestAccessToken($request),
            reason: $data['reason'] ?? null,
        );

        return ApiResponse::success(
            new OrderResource($order),
            'Pesanan berhasil dibatalkan dan reservasi stok telah dilepas.',
        );
    }

    public function complete(Request $request, string $code): JsonResponse
    {
        $order = $this->checkoutService->confirmOrderDeliveryByBuyer(
            code: $code,
            user: $request->user(),
            guestTokenHash: GuestToken::hashFromRequest($request),
            rawGuestAccessToken: GuestToken::accessTokenFromRequest($request),
        );

        return ApiResponse::success(
            new OrderResource($order),
            'Pesanan berhasil dikonfirmasi selesai.',
        );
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
