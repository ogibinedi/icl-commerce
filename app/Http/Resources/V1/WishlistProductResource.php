<?php

namespace App\Http\Resources\V1;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class WishlistProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = (new PublicProductSummaryResource($this->resource))->resolve($request);
        $activeVariants = $this->relationLoaded('variants') ? $this->variants : collect();
        $inStockVariants = $activeVariants->filter(static function (ProductVariant $variant): bool {
            $inventory = $variant->relationLoaded('inventory') ? $variant->inventory : null;

            return $inventory !== null && $inventory->availableQty() > 0;
        });

        $hasRequiredAddons = $this->relationLoaded('addonGroups')
            && $this->addonGroups->contains('is_required', true);

        $defaultVariant = $activeVariants->count() === 1 ? $activeVariants->first() : null;
        $detailUrl = $this->store !== null && ! $this->store->is_default
            ? route('stores.products.show', [$this->store->slug, $this->slug], false)
            : route('products.show', $this->slug, false);

        return array_merge($summary, [
            'default_variant_id' => ($defaultVariant !== null && $inStockVariants->contains('id', $defaultVariant->id) && ! $hasRequiredAddons)
                ? $defaultVariant->id
                : null,
            'requires_selection' => $activeVariants->count() !== 1 || $hasRequiredAddons,
            'detail_url' => $detailUrl,
        ]);
    }
}
