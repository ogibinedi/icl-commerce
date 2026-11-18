<?php

namespace App\Http\Resources\V1;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $addons = $this->relationLoaded('addons') ? $this->addons : collect();
        $addonsUnitPrice = (int) $addons->sum('price_snapshot');
        $addonsUnitWeight = (int) $addons->sum('weight_grams_snapshot');

        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'sku' => $this->sku_snapshot,
            'product_name' => $this->product_name_snapshot,
            'attributes' => $this->attributes_snapshot ?? [],
            'unit_price' => $this->price_snapshot,
            'addons_unit_price' => $addonsUnitPrice,
            'effective_unit_price' => $this->price_snapshot + $addonsUnitPrice,
            'unit_weight_grams' => $this->weight_grams_snapshot + $addonsUnitWeight,
            'qty' => $this->qty,
            'subtotal' => $this->subtotal,
            'note' => $this->note,
            'addons' => OrderItemAddonResource::collection($addons)->resolve($request),
        ];
    }
}
