<?php

namespace App\Http\Resources\V1;

use App\Models\ProductAddonGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductAddonGroup
 */
class ProductAddonGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_required' => (bool) $this->is_required,
            'selection_mode' => $this->selection_mode,
            'sort_order' => $this->sort_order,
            'options' => ProductAddonOptionResource::collection($this->whenLoaded('options')),
        ];
    }
}
