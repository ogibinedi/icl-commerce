<?php

namespace App\Repositories\Eloquent;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Repositories\Contracts\ProductRepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentProductRepository implements ProductRepositoryContract
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForStore(int $storeId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Product::query()
            ->where('store_id', $storeId)
            ->with(['category', 'images', 'variants.inventory']);

        if (isset($filters['search']) && is_string($filters['search']) && $filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $query->where(function ($sub) use ($term): void {
                $sub->where('name', 'like', $term)
                    ->orWhereHas('variants', fn ($vq) => $vq->where('sku', 'like', $term));
            });
        }

        if (isset($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function findForStore(int $storeId, int $productId): ?Product
    {
        return Product::query()
            ->where('store_id', $storeId)
            ->whereKey($productId)
            ->with([
                'category.attributes.options',
                'attributeValues.attribute',
                'attributeValues.option',
                'variants.inventory',
                'variants.optionValues.attribute',
                'variants.optionValues.option',
                'images',
            ])
            ->first();
    }

    public function findVariantForStore(int $storeId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()
            ->where('store_id', $storeId)
            ->whereKey($variantId)
            ->with(['product', 'inventory'])
            ->first();
    }

    public function slugExistsInStore(int $storeId, string $slug, ?int $ignoreProductId = null): bool
    {
        return Product::withTrashed()
            ->where('store_id', $storeId)
            ->where('slug', $slug)
            ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->exists();
    }

    public function skuExistsInStore(int $storeId, string $sku, ?int $ignoreVariantId = null): bool
    {
        return ProductVariant::withTrashed()
            ->where('store_id', $storeId)
            ->where('sku', $sku)
            ->when($ignoreVariantId !== null, fn ($q) => $q->where('id', '!=', $ignoreVariantId))
            ->exists();
    }
}
