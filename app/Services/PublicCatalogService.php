<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Repositories\Contracts\ProductRepositoryContract;
use App\Repositories\Contracts\StoreRepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class PublicCatalogService
{
    public function __construct(
        private readonly ProductRepositoryContract $products,
        private readonly StoreRepositoryContract $stores,
    ) {}

    /**
     * @return Collection<int, Category>
     */
    public function listActiveCategoryTree(): Collection
    {
        return Category::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->with([
                'children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
                'attributes' => fn ($q) => $q->where('is_filterable', true)->with('options'),
            ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function getCategoryWithAttributesBySlug(string $slug): Category
    {
        $category = Category::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with(['attributes.options'])
            ->first();

        if ($category === null) {
            abort(404, 'Kategori tidak ditemukan.');
        }

        return $category;
    }

    public function getActiveStoreBySlug(string $slug): Store
    {
        $store = $this->stores->findActiveBySlug($slug);
        if ($store === null) {
            abort(404, 'Toko tidak ditemukan.');
        }

        return $store;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listPublicProducts(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->products->paginatePublic($filters, $perPage);
    }

    public function getPublicProductDetail(string $productSlug, ?string $storeSlug = null): Product
    {
        $product = $this->products->findPublicBySlug($productSlug, $storeSlug);
        if ($product === null) {
            abort(404, 'Produk tidak ditemukan.');
        }

        return $product;
    }
}
