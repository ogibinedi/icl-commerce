<?php

namespace App\Http\Resources\V1;

use App\Models\CartItem;
use App\Support\MediaUrl;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CartItem
 */
class CartItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $variant = $this->variant;
        $product = $variant?->product;
        $store = $product?->store;

        $basePrice = (int) ($variant?->price ?? 0);
        $addonsUnitPrice = 0;
        $addonsUnitWeight = 0;

        $stockLimits = [
            $variant?->inventory?->availableQty() ?? 0,
        ];

        $isAvailable = $variant !== null
            && $variant->is_active
            && $product !== null
            && $product->is_active;

        foreach ($this->addons as $cartAddon) {
            $opt = $cartAddon->addonOption;
            if ($opt === null || ! $opt->is_active) {
                $isAvailable = false;

                continue;
            }

            $addonsUnitPrice += $opt->price;
            $addonsUnitWeight += $opt->weight_grams;

            if ($opt->linked_variant_id !== null) {
                $linked = $opt->linkedVariant;
                if ($linked === null || ! $linked->is_active) {
                    $isAvailable = false;
                    $stockLimits[] = 0;
                } else {
                    $stockLimits[] = $linked->inventory?->availableQty() ?? 0;
                }
            }
        }

        $maxAvailableQty = $isAvailable ? max(0, min($stockLimits)) : 0;
        $effectiveUnitPrice = $basePrice + $addonsUnitPrice;
        $baseChargeableWeight = $variant !== null
            ? Money::chargeableWeightGrams(
                $variant->weight_grams,
                $variant->length_cm,
                $variant->width_cm,
                $variant->height_cm,
            )
            : 0;
        $unitWeightGrams = $baseChargeableWeight + $addonsUnitWeight;

        $image = $variant?->images?->first() ?? $product?->images?->first();
        $thumbPath = $image?->path_thumb ?? $image?->path_medium ?? $image?->path_original;

        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'sku' => $variant?->sku,
            'product_id' => $product?->id,
            'product_name' => $product?->name,
            'product_slug' => $product?->slug,
            'store' => $store !== null ? [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'supports_pickup' => (bool) $store->supports_pickup,
            ] : null,
            'attributes' => $variant?->attributes_snapshot ?? [],
            'thumbnail_url' => $thumbPath !== null ? MediaUrl::publicPath($thumbPath) : null,
            'qty' => $this->qty,
            'note' => $this->note,
            'unit_price' => $basePrice,
            'addons_unit_price' => $addonsUnitPrice,
            'effective_unit_price' => $effectiveUnitPrice,
            'subtotal' => $effectiveUnitPrice * $this->qty,
            'unit_weight_grams' => $unitWeightGrams,
            'total_weight_grams' => $unitWeightGrams * $this->qty,
            'available_stock' => $maxAvailableQty,
            'in_stock' => $maxAvailableQty >= $this->qty && $isAvailable,
            'addons' => CartItemAddonResource::collection($this->addons)->resolve($request),
        ];
    }
}
