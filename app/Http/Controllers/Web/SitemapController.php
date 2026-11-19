<?php

namespace App\Http\Controllers\Web;

use App\Enums\StoreStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public const CACHE_KEY = 'seo:sitemap:xml:v1';

    public function __invoke(): Response
    {
        $ttlSeconds = max(1, (int) config('commerce.catalog.sitemap_cache_ttl_seconds', 300));

        /** @var string $xml */
        $xml = Cache::remember(self::CACHE_KEY, now()->addSeconds($ttlSeconds), function (): string {
            $urls = [
                [
                    'loc' => route('home'),
                    'lastmod' => now()->utc()->toAtomString(),
                    'changefreq' => 'daily',
                    'priority' => '1.0',
                ],
            ];

            Category::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['slug', 'updated_at'])
                ->each(function (Category $category) use (&$urls): void {
                    $urls[] = [
                        'loc' => route('catalog', ['category' => $category->slug]),
                        'lastmod' => $category->updated_at?->utc()->toAtomString(),
                        'changefreq' => 'weekly',
                        'priority' => '0.7',
                    ];
                });

            Store::query()
                ->where('status', StoreStatus::ACTIVE)
                ->orderBy('id')
                ->get(['slug', 'updated_at'])
                ->each(function (Store $store) use (&$urls): void {
                    $urls[] = [
                        'loc' => route('stores.show', $store->slug),
                        'lastmod' => $store->updated_at?->utc()->toAtomString(),
                        'changefreq' => 'daily',
                        'priority' => '0.7',
                    ];
                });

            Product::query()
                ->where('is_active', true)
                ->whereHas('store', fn ($q) => $q->where('status', StoreStatus::ACTIVE))
                ->whereHas('variants', fn ($q) => $q->where('is_active', true))
                ->with('store:id,slug,is_default')
                ->orderByDesc('updated_at')
                ->limit(2000)
                ->get(['id', 'store_id', 'slug', 'updated_at'])
                ->each(function (Product $product) use (&$urls): void {
                    $loc = $product->store?->is_default
                        ? route('products.show', $product->slug)
                        : route('stores.products.show', [$product->store->slug, $product->slug]);

                    $urls[] = [
                        'loc' => $loc,
                        'lastmod' => $product->updated_at?->utc()->toAtomString(),
                        'changefreq' => 'daily',
                        'priority' => '0.9',
                    ];
                });

            CmsPage::query()
                ->where('is_published', true)
                ->orderBy('sort_order')
                ->get(['slug', 'updated_at'])
                ->each(function (CmsPage $page) use (&$urls): void {
                    $urls[] = [
                        'loc' => route('pages.show', $page->slug),
                        'lastmod' => $page->updated_at?->utc()->toAtomString(),
                        'changefreq' => 'monthly',
                        'priority' => '0.6',
                    ];
                });

            return view('seo.sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }
}
