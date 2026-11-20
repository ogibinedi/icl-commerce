<?php

namespace App\Repositories\Eloquent;

use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Models\CatalogAttribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Repositories\Contracts\ProductRepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $normalized = mb_substr(trim($filters['search']), 0, 120);
            $term = '%'.addcslashes($normalized, '%_\\').'%';
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('name', 'like', $term)
                    ->orWhereHas('variants', fn (Builder $vq) => $vq->where('sku', 'like', $term));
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

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePublic(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->basePublicSummaryQuery()
            ->withMin(['variants as min_price' => fn (Builder $vq) => $vq->where('is_active', true)], 'price')
            ->withMax(['variants as max_price' => fn (Builder $vq) => $vq->where('is_active', true)], 'price');

        if (! empty($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $normalized = mb_substr(trim($filters['q']), 0, 120);
            $term = '%'.addcslashes($normalized, '%_\\').'%';
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('name', 'like', $term)
                    ->orWhereHas('variants', fn (Builder $vq) => $vq
                        ->where('is_active', true)
                        ->where('sku', 'like', $term));
            });
        }

        if (! empty($filters['store'])) {
            $storeSlug = (string) $filters['store'];
            $query->whereHas('store', fn (Builder $sq) => $sq->where('slug', $storeSlug));
        }

        if (! empty($filters['category'])) {
            $categoryIds = $this->resolveCategoryTreeIds((string) $filters['category']);
            if ($categoryIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('category_id', $categoryIds);
            }
        }

        if (isset($filters['min_price']) || isset($filters['max_price'])) {
            $minPrice = isset($filters['min_price']) ? (int) $filters['min_price'] : null;
            $maxPrice = isset($filters['max_price']) ? (int) $filters['max_price'] : null;

            $query->whereHas('variants', function (Builder $vq) use ($minPrice, $maxPrice): void {
                $vq->where('is_active', true);
                if ($minPrice !== null) {
                    $vq->where('price', '>=', $minPrice);
                }
                if ($maxPrice !== null) {
                    $vq->where('price', '<=', $maxPrice);
                }
            });
        }

        if (! empty($filters['in_stock'])) {
            $query->whereHas('variants', function (Builder $vq): void {
                $vq->where('is_active', true)
                    ->whereHas('inventory', fn (Builder $iq) => $iq->whereRaw('(qty_on_hand - qty_reserved) > 0'));
            });
        }

        if (! empty($filters['attrs']) && is_array($filters['attrs'])) {
            $this->applyDynamicAttributeFilters($query, $filters['attrs']);
        }

        $sort = $filters['sort'] ?? 'newest';
        match ($sort) {
            'price_asc' => $query->orderBy('min_price')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('min_price')->orderByDesc('id'),
            'name_asc' => $query->orderBy('name')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };

        return $query->paginate($perPage);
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
                'addonGroups.options.linkedVariant.inventory',
                'addonGroups.options.linkedVariant.product',
                'images',
            ])
            ->first();
    }

    public function findPublicBySlug(string $productSlug, ?string $storeSlug = null): ?Product
    {
        $query = Product::query()
            ->where('slug', $productSlug)
            ->where('is_active', true)
            ->whereHas('store', fn (Builder $sq) => $sq->where('status', StoreStatus::ACTIVE))
            ->whereHas('variants', fn (Builder $vq) => $vq->where('is_active', true));

        if ($storeSlug !== null && $storeSlug !== '') {
            $query->whereHas('store', fn (Builder $sq) => $sq->where('slug', $storeSlug));
        } else {
            // In multi-store setups, prefer the default store when store slug is omitted.
            $query->orderByDesc(
                Store::query()
                    ->select('is_default')
                    ->whereColumn('stores.id', 'products.store_id')
                    ->limit(1),
            );
        }

        return $query->with([
            'store' => fn ($sq) => $sq->withCount([
                'products as active_products_count' => fn (Builder $pq) => $pq->where('is_active', true),
            ]),
            'category',
            'attributeValues.attribute',
            'attributeValues.option',
            'variants' => fn ($vq) => $vq
                ->where('is_active', true)
                ->with(['inventory', 'optionValues.attribute', 'optionValues.option'])
                ->orderBy('id'),
            'addonGroups.options' => fn ($oq) => $oq
                ->where('is_active', true)
                ->with(['linkedVariant.inventory', 'linkedVariant.product']),
            'images',
        ])
            ->withCount(['reviews as visible_reviews_count' => fn (Builder $rq) => $rq->where('is_visible', true)])
            ->withAvg(['reviews as visible_reviews_avg' => fn (Builder $rq) => $rq->where('is_visible', true)], 'rating')
            ->first();
    }

    public function findPublicById(int $productId): ?Product
    {
        return Product::query()
            ->whereKey($productId)
            ->where('is_active', true)
            ->whereHas('store', fn (Builder $sq) => $sq->where('status', StoreStatus::ACTIVE))
            ->whereHas('variants', fn (Builder $vq) => $vq->where('is_active', true))
            ->with(['category'])
            ->first();
    }

    /**
     * @param  list<int>  $excludeProductIds
     * @return Collection<int, Product>
     */
    public function findRecommendedProducts(Product $product, int $limit = 8, array $excludeProductIds = []): Collection
    {
        $limit = max(1, min(20, $limit));
        $excludedIds = array_values(array_unique(array_merge([$product->id], $excludeProductIds)));

        $parentCategoryId = $product->relationLoaded('category')
            ? $product->category?->parent_id
            : Category::query()->whereKey($product->category_id)->value('parent_id');

        $relatedCategoryIds = [$product->category_id];
        $childIds = Category::query()
            ->where('parent_id', $product->category_id)
            ->where('is_active', true)
            ->pluck('id')
            ->all();
        $relatedCategoryIds = array_merge($relatedCategoryIds, $childIds);

        if ($parentCategoryId !== null) {
            $relatedCategoryIds[] = (int) $parentCategoryId;
            $siblingIds = Category::query()
                ->where('parent_id', $parentCategoryId)
                ->where('is_active', true)
                ->pluck('id')
                ->all();
            $relatedCategoryIds = array_merge($relatedCategoryIds, $siblingIds);
        }

        $relatedCategoryIds = array_values(array_unique(array_map('intval', $relatedCategoryIds)));

        $categoryMatches = $this->basePublicSummaryQuery()
            ->whereNotIn('id', $excludedIds)
            ->whereIn('category_id', $relatedCategoryIds)
            ->withExists([
                'variants as has_available_stock' => fn (Builder $vq) => $vq
                    ->where('is_active', true)
                    ->whereHas('inventory', fn (Builder $iq) => $iq->whereRaw('(qty_on_hand - qty_reserved) > 0')),
            ])
            ->orderByRaw('CASE WHEN category_id = ? THEN 1 ELSE 0 END DESC', [$product->category_id])
            ->orderByDesc('has_available_stock')
            ->orderByDesc('visible_reviews_avg')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $remaining = $limit - $categoryMatches->count();
        if ($remaining <= 0) {
            return $categoryMatches;
        }

        $alreadyPickedIds = array_values(array_unique(array_merge(
            $excludedIds,
            $categoryMatches->pluck('id')->all(),
        )));

        $fallbackMatches = $this->basePublicSummaryQuery()
            ->whereNotIn('id', $alreadyPickedIds)
            ->withExists([
                'variants as has_available_stock' => fn (Builder $vq) => $vq
                    ->where('is_active', true)
                    ->whereHas('inventory', fn (Builder $iq) => $iq->whereRaw('(qty_on_hand - qty_reserved) > 0')),
            ])
            ->orderByDesc('has_available_stock')
            ->orderByDesc(function ($sub): void {
                $sub->from('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
                    ->selectRaw('COALESCE(SUM(order_items.qty), 0)')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->whereIn('orders.status', [
                        OrderStatus::PAID->value,
                        OrderStatus::PACKED->value,
                        OrderStatus::SHIPPED->value,
                        OrderStatus::COMPLETED->value,
                    ]);
            })
            ->orderByDesc('visible_reviews_avg')
            ->orderByDesc('id')
            ->limit($remaining)
            ->get();

        return $categoryMatches->concat($fallbackMatches);
    }

    /**
     * @param  list<int>  $excludeProductIds
     * @return Collection<int, Product>
     */
    public function findMoreFromStore(int $storeId, array $excludeProductIds = [], int $limit = 4): Collection
    {
        $limit = max(1, min(20, $limit));
        $excludedIds = array_values(array_unique(array_map('intval', $excludeProductIds)));

        return $this->basePublicSummaryQuery()
            ->where('store_id', $storeId)
            ->when($excludedIds !== [], fn (Builder $q) => $q->whereNotIn('id', $excludedIds))
            ->withExists([
                'variants as has_available_stock' => fn (Builder $vq) => $vq
                    ->where('is_active', true)
                    ->whereHas('inventory', fn (Builder $iq) => $iq->whereRaw('(qty_on_hand - qty_reserved) > 0')),
            ])
            ->orderByDesc('has_available_stock')
            ->orderByDesc('visible_reviews_avg')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    private function basePublicSummaryQuery(): Builder
    {
        return Product::query()
            ->where('is_active', true)
            ->whereHas('store', fn (Builder $sq) => $sq->where('status', StoreStatus::ACTIVE))
            ->whereHas('variants', fn (Builder $vq) => $vq->where('is_active', true))
            ->with([
                'store',
                'category',
                'images',
                'variants' => fn ($vq) => $vq->where('is_active', true)->with('inventory'),
            ])
            ->withCount(['reviews as visible_reviews_count' => fn (Builder $rq) => $rq->where('is_visible', true)])
            ->withAvg(['reviews as visible_reviews_avg' => fn (Builder $rq) => $rq->where('is_visible', true)], 'rating');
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
            ->when($ignoreProductId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreProductId))
            ->exists();
    }

    public function skuExistsInStore(int $storeId, string $sku, ?int $ignoreVariantId = null): bool
    {
        return ProductVariant::withTrashed()
            ->where('store_id', $storeId)
            ->where('sku', $sku)
            ->when($ignoreVariantId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreVariantId))
            ->exists();
    }

    /**
     * @return list<int>
     */
    private function resolveCategoryTreeIds(string $slug): array
    {
        $category = Category::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)])
            ->first();

        if ($category === null) {
            return [];
        }

        $ids = [$category->id];
        foreach ($category->children as $child) {
            $ids[] = $child->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function applyDynamicAttributeFilters(Builder $query, array $attrs): void
    {
        $codes = array_slice(
            array_values(array_filter(array_keys($attrs), fn ($code) => is_string($code) && $code !== '')),
            0,
            10,
        );
        if ($codes === []) {
            return;
        }

        $filterableAttributes = CatalogAttribute::query()
            ->whereIn('code', $codes)
            ->where('is_filterable', true)
            ->with('options')
            ->get()
            ->keyBy('code');

        foreach ($codes as $code) {
            if (! $filterableAttributes->has($code)) {
                continue;
            }

            $rawValues = $attrs[$code] ?? null;
            /** @var CatalogAttribute $attribute */
            $attribute = $filterableAttributes->get($code);
            $optionCodes = is_array($rawValues)
                ? array_slice(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $rawValues)), 0, 20)
                : array_slice(array_filter(array_map('trim', explode(',', (string) $rawValues))), 0, 20);

            $optionIds = $attribute->options
                ->whereIn('code', array_map('strtolower', $optionCodes))
                ->pluck('id')
                ->all();

            if ($optionIds === []) {
                $query->whereRaw('1 = 0');

                return;
            }

            if ($attribute->is_variant) {
                $query->whereHas('variants', function (Builder $vq) use ($attribute, $optionIds): void {
                    $vq->where('is_active', true)
                        ->whereHas('optionValues', fn (Builder $ovq) => $ovq
                            ->where('attribute_id', $attribute->id)
                            ->whereIn('option_id', $optionIds));
                });
            } else {
                $query->whereHas('attributeValues', fn (Builder $avq) => $avq
                    ->where('attribute_id', $attribute->id)
                    ->whereIn('option_id', $optionIds));
            }
        }
    }
}
