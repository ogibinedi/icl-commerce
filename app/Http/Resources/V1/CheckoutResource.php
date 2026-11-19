<?php

namespace App\Http\Resources\V1;

use App\Models\Checkout;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Checkout
 */
class CheckoutResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'currency' => config('commerce.currency', 'IDR'),
            'grand_total' => $this->grand_total,
            'customer_snapshot' => $this->customer_snapshot,
            'address_snapshot' => $this->address_snapshot,
            'expires_at' => $this->expires_at?->utc()->toIso8601ZuluString(),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'orders' => OrderResource::collection($this->whenLoaded('orders')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
