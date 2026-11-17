<?php

namespace App\Http\Resources\V1;

use App\Models\CatalogAttribute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CatalogAttribute
 */
class CatalogAttributeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'input_type' => $this->input_type->value,
            'unit' => $this->unit,
            'is_variant' => (bool) $this->is_variant,
            'is_filterable' => (bool) $this->is_filterable,
            'is_required' => $this->whenPivotLoaded('category_attributes', fn () => (bool) $this->pivot->is_required),
            'sort_order' => $this->whenPivotLoaded('category_attributes', fn () => (int) $this->pivot->sort_order),
            'options' => AttributeOptionResource::collection($this->whenLoaded('options')),
        ];
    }
}
