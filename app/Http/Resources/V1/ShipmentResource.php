<?php

namespace App\Http\Resources\V1;

use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shipment
 */
class ShipmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'courier' => $this->courier,
            'service' => $this->service,
            'etd_days' => $this->etd_days,
            'tracking_number' => $this->tracking_number,
            'status' => $this->status,
            'shipped_at' => $this->shipped_at?->utc()->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->utc()->toIso8601ZuluString(),
            'tracking_summary' => $this->when(
                is_array($this->tracking_payload) && isset($this->tracking_payload['data']),
                fn (): array => [
                    'delivered' => (bool) ($this->tracking_payload['data']['delivered'] ?? false),
                    'status' => $this->tracking_payload['data']['delivery_status']['status']
                        ?? $this->tracking_payload['data']['summary']['status']
                        ?? null,
                    'receiver_name' => $this->tracking_payload['data']['delivery_status']['pod_receiver']
                        ?? $this->tracking_payload['data']['summary']['receiver_name']
                        ?? null,
                    'manifests' => is_array($this->tracking_payload['data']['manifest'] ?? null)
                        ? $this->tracking_payload['data']['manifest']
                        : [],
                ],
            ),
        ];
    }
}
