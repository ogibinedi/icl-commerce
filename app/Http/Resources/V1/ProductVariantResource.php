<?php

namespace App\Http\Resources\V1;

use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductVariant
 */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $inventory = $this->relationLoaded('inventory') ? $this->inventory : null;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'is_default' => (bool) $this->is_default,
            'attributes_snapshot' => $this->attributes_snapshot ?? [],
            'price' => $this->price,
            'currency' => config('commerce.currency'),
            'weight_grams' => $this->weight_grams,
            'chargeable_weight_grams' => Money::chargeableWeightGrams(
                $this->weight_grams,
                $this->length_cm,
                $this->width_cm,
                $this->height_cm,
            ),
            'length_cm' => $this->length_cm,
            'width_cm' => $this->width_cm,
            'height_cm' => $this->height_cm,
            'is_active' => (bool) $this->is_active,
            'inventory' => $inventory !== null ? [
                'qty_on_hand' => $inventory->qty_on_hand,
                'qty_reserved' => $inventory->qty_reserved,
                'qty_available' => $inventory->availableQty(),
            ] : null,
        ];
    }
}
