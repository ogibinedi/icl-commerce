<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\PackOrderRequest;
use App\Http\Requests\Api\V1\StoreAdmin\RefundOrderRequest;
use App\Http\Requests\Api\V1\StoreAdmin\ShipOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Http\Resources\V1\ShipmentResource;
use App\Http\Responses\ApiResponse;
use App\Services\ShippingService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderShippingController extends Controller
{
    public function __construct(
        private readonly ShippingService $shippingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && $rawStatus !== ''
            ? OrderStatus::tryFrom(strtolower(trim($rawStatus)))
            : null;
        $rawSearch = $request->query('q');
        $search = is_string($rawSearch) ? $rawSearch : null;
        $perPage = (int) $request->integer('per_page', 15);

        $orders = $this->shippingService->listStoreOrders($storeContext->id, $status, $perPage, $search);

        return ApiResponse::paginated(OrderResource::collection($orders));
    }

    public function show(Request $request, string $store, int $orderId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $order = $this->shippingService->getStoreOrderDetail($storeContext->id, $orderId);

        return ApiResponse::success(new OrderResource($order));
    }

    public function pack(PackOrderRequest $request, string $store, int $orderId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $order = $this->shippingService->markOrderPacked(
            storeId: $storeContext->id,
            orderId: $orderId,
            admin: $request->user(),
            note: $data['note'] ?? null,
        );

        return ApiResponse::success(
            new OrderResource($order),
            'Pesanan berhasil diperbarui menjadi sedang dikemas.',
        );
    }

    public function ship(ShipOrderRequest $request, string $store, int $orderId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $order = $this->shippingService->shipOrder(
            storeId: $storeContext->id,
            orderId: $orderId,
            courier: (string) $data['courier'],
            trackingNumber: (string) $data['tracking_number'],
            admin: $request->user(),
            service: $data['service'] ?? null,
            note: $data['note'] ?? null,
        );

        return ApiResponse::success(
            new OrderResource($order),
            'Nomor resi berhasil disimpan dan status pesanan menjadi dikirim.',
        );
    }

    public function syncTracking(Request $request, string $store, int $orderId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $result = $this->shippingService->syncStoreOrderTracking($storeContext->id, $orderId);

        return ApiResponse::success(
            [
                'order' => (new OrderResource($result['order']))->resolve($request),
                'shipment' => (new ShipmentResource($result['shipment']))->resolve($request),
                'tracking' => $result['tracking'],
            ],
            'Status pelacakan pengiriman berhasil diperbarui.',
        );
    }

    public function refund(RefundOrderRequest $request, string $store, int $orderId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $order = $this->shippingService->refundStoreOrder(
            storeId: $storeContext->id,
            orderId: $orderId,
            admin: $request->user(),
            reason: (string) $data['reason'],
            restockItems: (bool) ($data['restock_items'] ?? false),
        );

        return ApiResponse::success(
            new OrderResource($order),
            'Pesanan berhasil ditandai sebagai dana dikembalikan (refund).',
        );
    }
}
