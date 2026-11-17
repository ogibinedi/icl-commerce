<?php

namespace App\Http\Controllers\Web;

use App\Enums\StoreStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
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

        $xml = view('seo.sitemap', ['urls' => $urls])->render();

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }
}
