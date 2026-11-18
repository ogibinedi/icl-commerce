<?php

namespace App\Http\Resources\V1;

use App\Models\CartItemAddon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CartItemAddon
 */
class CartItemAddonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $option = $this->addonOption;
        $linked = $option?->linkedVariant;
        $availableStock = $linked !== null && $linked->inventory !== null
            ? $linked->inventory->availableQty()
            : null;
        $inStock = $linked === null
            ? (bool) ($option?->is_active ?? false)
            : ((bool) $linked->is_active && ($availableStock ?? 0) > 0);

        return [
            'id' => $this->id,
            'addon_option_id' => $this->addon_option_id,
            'group_name' => $option?->group?->name,
            'label' => $option?->label,
            'condition_label' => $option?->condition_label,
            'linked_variant_id' => $option?->linked_variant_id,
            'linked_sku' => $linked?->sku,
            'price' => (int) ($option?->price ?? 0),
            'weight_grams' => (int) ($option?->weight_grams ?? 0),
            'available_stock' => $availableStock,
            'in_stock' => $inStock,
        ];
    }
}
