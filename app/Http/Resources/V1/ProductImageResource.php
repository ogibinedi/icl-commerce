<?php

namespace App\Http\Resources\V1;

use App\Models\ProductImage;
use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductImage
 */
class ProductImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'url_original' => MediaUrl::publicDisk($this->path_original),
            'url_medium' => MediaUrl::publicDisk($this->path_medium),
            'url_thumb' => MediaUrl::publicDisk($this->path_thumb),
            'sort_order' => $this->sort_order,
            'is_primary' => (bool) $this->is_primary,
        ];
    }
}
