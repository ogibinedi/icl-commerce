<?php

namespace App\Http\Resources\V1\Concerns;

use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

trait FormatsPublicProduct
{
    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{min: int, max: int, in_stock: bool}
     */
    protected function summarizeVariants(Collection $variants): array
    {
        if ($variants->isEmpty()) {
            return ['min' => 0, 'max' => 0, 'in_stock' => false];
        }

        $min = (int) $variants->min('price');
        $max = (int) $variants->max('price');
        $inStock = $variants->contains(function (ProductVariant $variant): bool {
            $inventory = $variant->relationLoaded('inventory') ? $variant->inventory : null;

            return $inventory !== null && $inventory->availableQty() > 0;
        });

        return [
            'min' => $min,
            'max' => $max,
            'in_stock' => $inStock,
        ];
    }

    protected function resolveThumbnailUrl(): ?string
    {
        if (! $this->relationLoaded('images') || $this->images->isEmpty()) {
            return null;
        }

        $primary = $this->images->firstWhere('is_primary', true) ?? $this->images->first();
        $path = $primary?->path_thumb ?? $primary?->path_medium ?? $primary?->path_original;

        return is_string($path) ? Storage::disk('public')->url($path) : null;
    }
}
