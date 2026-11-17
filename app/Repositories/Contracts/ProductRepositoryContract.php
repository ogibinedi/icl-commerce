<?php

namespace App\Repositories\Contracts;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ProductRepositoryContract
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForStore(int $storeId, array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePublic(array $filters, int $perPage): LengthAwarePaginator;

    public function findForStore(int $storeId, int $productId): ?Product;

    public function findPublicBySlug(string $productSlug, ?string $storeSlug = null): ?Product;

    public function findVariantForStore(int $storeId, int $variantId): ?ProductVariant;

    public function slugExistsInStore(int $storeId, string $slug, ?int $ignoreProductId = null): bool;

    public function skuExistsInStore(int $storeId, string $sku, ?int $ignoreVariantId = null): bool;
}
