<?php

namespace App\Http\Resources\V1;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'checkout_code' => $this->whenLoaded('checkout', fn () => $this->checkout?->code),
            'customer' => $this->whenLoaded('checkout', fn () => $this->checkout?->customer_snapshot),
            'payments' => $this->when(
                $this->relationLoaded('checkout') && $this->checkout !== null && $this->checkout->relationLoaded('payments'),
                fn () => PaymentResource::collection($this->checkout->payments),
            ),
            'fulfillment_type' => $this->fulfillment_type->value,
            'fulfillment_label' => $this->fulfillment_type->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'currency' => config('commerce.currency', 'IDR'),
            'subtotal' => $this->subtotal,
            'shipping_cost' => $this->shipping_cost,
            'total' => $this->total,
            'address_snapshot' => $this->address_snapshot,
            'courier_snapshot' => $this->courier_snapshot,
            'expires_at' => $this->expires_at?->utc()->toIso8601ZuluString(),
            'shipped_at' => $this->shipped_at?->utc()->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->utc()->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->utc()->toIso8601ZuluString(),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'store' => $this->whenLoaded('store', fn () => [
                'id' => $this->store?->id,
                'name' => $this->store?->name,
                'slug' => $this->store?->slug,
            ]),
            'shipment' => new ShipmentResource($this->whenLoaded('shipment')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'status_histories' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistories')),
        ];
    }
}
