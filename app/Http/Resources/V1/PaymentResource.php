<?php

namespace App\Http\Resources\V1;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes safe payment details without leaking private filesystem paths.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = is_array($this->payload) ? $this->payload : [];

        return [
            'id' => $this->id,
            'checkout_id' => $this->checkout_id,
            'external_order_id' => $this->external_order_id,
            'provider' => $this->provider->value,
            'provider_label' => $this->provider->label(),
            'method' => $this->method,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'needs_review' => (bool) ($this->needs_review ?? false),
            'review_reason' => $this->review_reason,
            'currency' => config('commerce.currency', 'IDR'),
            'gross_amount' => $this->gross_amount,
            'snap_token' => $this->snap_token,
            'redirect_url' => $this->redirect_url,
            'has_proof' => is_string($this->proof_path) && $this->proof_path !== '',
            'manual_proof' => $payload['manual_proof'] ?? null,
            'verification' => $payload['verification'] ?? null,
            'verified_at' => $this->verified_at?->utc()->toIso8601ZuluString(),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'checkout_code' => $this->whenLoaded('checkout', fn () => $this->checkout?->code),
            'orders' => $this->when(
                $this->relationLoaded('checkout') && $this->checkout !== null && $this->checkout->relationLoaded('orders'),
                fn () => $this->checkout->orders->map(static fn ($order): array => [
                    'id' => $order->id,
                    'code' => $order->code,
                    'status' => $order->status->value,
                    'status_label' => $order->status->label(),
                    'total' => $order->total,
                ])->values()->all(),
            ),
        ];
    }
}
