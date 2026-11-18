<?php

namespace App\Http\Resources\V1;

use App\Models\OrderItemAddon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItemAddon
 */
class OrderItemAddonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'addon_option_id' => $this->addon_option_id,
            'linked_variant_id' => $this->linked_variant_id,
            'group_name' => $this->group_name_snapshot,
            'label' => $this->label_snapshot,
            'condition_label' => $this->condition_label_snapshot,
            'sku' => $this->sku_snapshot,
            'unit_price' => $this->price_snapshot,
            'unit_weight_grams' => $this->weight_grams_snapshot,
            'qty' => $this->qty,
            'subtotal' => $this->subtotal,
        ];
    }
}
