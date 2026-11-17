<?php

namespace App\Http\Resources\V1;

use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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
        $disk = Storage::disk('public');

        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'url_original' => $disk->url($this->path_original),
            'url_medium' => $this->path_medium !== null ? $disk->url($this->path_medium) : null,
            'url_thumb' => $this->path_thumb !== null ? $disk->url($this->path_thumb) : null,
            'sort_order' => $this->sort_order,
            'is_primary' => (bool) $this->is_primary,
        ];
    }
}
