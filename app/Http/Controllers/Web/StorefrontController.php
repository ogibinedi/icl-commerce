<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PublicCatalogFilterRequest;
use App\Http\Resources\V1\PublicProductDetailResource;
use App\Http\Resources\V1\PublicProductSummaryResource;
use App\Models\Category;
use App\Services\ProductReviewService;
use App\Services\PublicCatalogService;
use App\Services\SiteConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalogService,
        private readonly ProductReviewService $reviewService,
        private readonly SiteConfigService $siteConfigService,
    ) {}

    public function index(PublicCatalogFilterRequest $request): View
    {
        $filters = $request->validated();
        $defaultPerPage = (int) config('commerce.catalog.default_per_page', 20);
        $perPage = (int) ($filters['per_page'] ?? $defaultPerPage);

        $categories = $this->catalogService->listActiveCategoryTree();
        $selectedCategory = ! empty($filters['category'])
            ? $this->findCategoryInTree($categories, (string) $filters['category'])
            : null;
        $paginator = $this->catalogService->listPublicProducts($filters, $perPage);

        $items = PublicProductSummaryResource::collection($paginator->getCollection())->resolve($request);

        return view('storefront.catalog', [
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $items,
            'paginator' => $paginator,
            'filters' => $filters,
            'activeStore' => null,
        ]);
    }

    public function store(PublicCatalogFilterRequest $request, string $slug): View
    {
        $store = $this->catalogService->getActiveStoreBySlug($slug);
        $filters = array_merge($request->validated(), ['store' => $store->slug]);
        $defaultPerPage = (int) config('commerce.catalog.default_per_page', 20);
        $perPage = (int) ($filters['per_page'] ?? $defaultPerPage);

        $categories = $this->catalogService->listActiveCategoryTree();
        $selectedCategory = ! empty($filters['category'])
            ? $this->findCategoryInTree($categories, (string) $filters['category'])
            : null;
        $paginator = $this->catalogService->listPublicProducts($filters, $perPage);
        $items = PublicProductSummaryResource::collection($paginator->getCollection())->resolve($request);

        return view('storefront.catalog', [
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $items,
            'paginator' => $paginator,
            'filters' => $filters,
            'activeStore' => $store,
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $storeSlug = is_string($request->query('store')) ? $request->query('store') : null;

        return $this->renderProductDetail($request, $slug, $storeSlug);
    }

    public function showInStore(Request $request, string $storeSlug, string $productSlug): View
    {
        return $this->renderProductDetail($request, $productSlug, $storeSlug);
    }

    private function renderProductDetail(Request $request, string $productSlug, ?string $storeSlug): View
    {
        $product = $this->catalogService->getPublicProductDetail($productSlug, $storeSlug);
        $detail = (new PublicProductDetailResource($product))->toResponse($request)->getData(true);

        $canonicalUrl = $product->store->is_default
            ? route('products.show', $product->slug)
            : route('stores.products.show', [$product->store->slug, $product->slug]);

        $primaryImage = collect($detail['images'] ?? [])->firstWhere('is_primary', true)
            ?? collect($detail['images'] ?? [])->first();

        $reviewsSummary = $this->reviewService->getPublicSummary($product->id);
        $recommendations = $this->catalogService->getProductRecommendations($product, 4, 4);
        $recommendedProducts = PublicProductSummaryResource::collection($recommendations['recommended'])->resolve($request);
        $moreFromStoreProducts = PublicProductSummaryResource::collection($recommendations['more_from_store'])->resolve($request);
        $policyPages = $this->siteConfigService->listPublishedPages()
            ->map(static fn ($page): array => [
                'slug' => $page->slug,
                'title' => $page->title,
                'url' => route('pages.show', $page->slug),
            ])
            ->values()
            ->all();

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $detail['name'],
            'description' => strip_tags((string) ($detail['description'] ?? $detail['name'])),
            'sku' => $detail['variants'][0]['sku'] ?? null,
            'image' => $primaryImage['url_medium'] ?? $primaryImage['url_original'] ?? null,
            'offers' => [
                '@type' => 'AggregateOffer',
                'priceCurrency' => $detail['currency'],
                'lowPrice' => $detail['price_min'],
                'highPrice' => $detail['price_max'],
                'offerCount' => count($detail['variants']),
                'availability' => $detail['in_stock']
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url' => $canonicalUrl,
            ],
        ];

        if ($reviewsSummary['reviews_count'] > 0 && $reviewsSummary['rating_avg'] !== null) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $reviewsSummary['rating_avg'],
                'reviewCount' => $reviewsSummary['reviews_count'],
            ];
        }

        return view('storefront.product-detail', [
            'product' => $detail,
            'reviewsSummary' => $reviewsSummary,
            'policyPages' => $policyPages,
            'isAuthenticated' => $request->user() !== null,
            'loginUrl' => route('login'),
            'recommendedProducts' => $recommendedProducts,
            'moreFromStoreProducts' => $moreFromStoreProducts,
            'canonicalUrl' => $canonicalUrl,
            'primaryImageUrl' => $primaryImage['url_medium'] ?? $primaryImage['url_original'] ?? null,
            'schemaJsonLd' => $schema,
        ]);
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function findCategoryInTree($categories, string $slug): ?Category
    {
        foreach ($categories as $category) {
            if ($category->slug === $slug) {
                return $category;
            }
            foreach ($category->children as $child) {
                if ($child->slug === $slug) {
                    return $child;
                }
            }
        }

        return null;
    }
}
