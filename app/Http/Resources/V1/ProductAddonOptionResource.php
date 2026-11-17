<?php

namespace App\Http\Resources\V1;

use App\Models\ProductAddonOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes safe option details without internal inventory quantities.
 *
 * @mixin ProductAddonOption
 */
class ProductAddonOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $linked = $this->relationLoaded('linkedVariant') ? $this->linkedVariant : null;
        $availableStock = $linked !== null && $linked->relationLoaded('inventory') && $linked->inventory !== null
            ? $linked->inventory->availableQty()
            : null;
        $inStock = $linked === null
            ? true
            : ((bool) $linked->is_active && ($availableStock ?? 0) > 0);

        return [
            'id' => $this->id,
            'linked_variant_id' => $this->linked_variant_id,
            'linked_sku' => $linked?->sku,
            'linked_product_slug' => $linked && $linked->relationLoaded('product') ? $linked->product?->slug : null,
            'label' => $this->label,
            'condition_label' => $this->condition_label,
            'price' => $this->price,
            'weight_grams' => $this->weight_grams,
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
            'available_stock' => $availableStock,
            'in_stock' => $inStock,
        ];
    }
}
