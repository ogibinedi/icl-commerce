<?php

namespace App\Http\Resources\V1;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class AdminProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'product_type' => $this->product_type->value,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'requires_shipping' => (bool) $this->requires_shipping,
            'preorder_days' => $this->preorder_days,
            'is_active' => (bool) $this->is_active,
            'specifications' => $this->whenLoaded('attributeValues', fn () => $this->attributeValues
                ->map(fn ($item) => [
                    'attribute_code' => $item->attribute?->code,
                    'attribute_name' => $item->attribute?->name,
                    'unit' => $item->attribute?->unit,
                    'option_code' => $item->option?->code,
                    'value' => $item->option?->value ?? $item->text_value,
                ])
                ->values()),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'addon_groups' => ProductAddonGroupResource::collection($this->whenLoaded('addonGroups')),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
