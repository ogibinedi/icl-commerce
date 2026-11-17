<?php

namespace App\Http\Resources\V1;

use App\Http\Resources\V1\Concerns\FormatsPublicProduct;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight catalog item payload optimized for mobile connections.
 *
 * @mixin Product
 */
class PublicProductSummaryResource extends JsonResource
{
    use FormatsPublicProduct;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = $this->summarizeVariants($this->variants);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'product_type' => $this->product_type->value,
            'price_min' => $summary['min'],
            'price_max' => $summary['max'],
            'currency' => config('commerce.currency'),
            'in_stock' => $summary['in_stock'],
            'thumbnail_url' => $this->resolveThumbnailUrl(),
            'store' => $this->whenLoaded('store', fn () => [
                'name' => $this->store?->name,
                'slug' => $this->store?->slug,
            ]),
            'category' => $this->whenLoaded('category', fn () => [
                'name' => $this->category?->name,
                'slug' => $this->category?->slug,
            ]),
        ];
    }
}
