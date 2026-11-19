<?php

namespace App\Support;

final class StorefrontShowcase
{
    /**
     * Curated hero slides for the storefront landing carousel.
     *
     * @return list<array{
     *     eyebrow: string,
     *     title_prefix: string,
     *     title_highlight: string,
     *     subtitle: string,
     *     badge_top: string,
     *     badge_value: string,
     *     badge_bottom: string,
     *     primary_cta_label: string,
     *     primary_cta_href: string,
     *     secondary_cta_label: string,
     *     secondary_cta_href: string,
     *     theme: string,
     * }>
     */
    public static function heroSlides(): array
    {
        return [
            [
                'eyebrow' => 'KOLEKSI TERKURASI',
                'title_prefix' => 'Tingkatkan Gaya',
                'title_highlight' => 'Keseharian Anda',
                'subtitle' => 'Temukan kurasi fashion harian, laptop kerja, dan komponen PC dengan stok terverifikasi dari toko tepercaya.',
                'badge_top' => 'STOK',
                'badge_value' => 'LIVE',
                'badge_bottom' => 'TERJAGA',
                'primary_cta_label' => 'Belanja Sekarang',
                'primary_cta_href' => '#katalog-produk',
                'secondary_cta_label' => 'Stok Ready',
                'secondary_cta_href' => route('catalog', ['in_stock' => 1]),
                'theme' => 'sage',
            ],
            [
                'eyebrow' => 'PERANGKAT & RAKITAN PC',
                'title_prefix' => 'Performa Andal',
                'title_highlight' => 'Spesifikasi Jelas',
                'subtitle' => 'Pilih laptop siap pakai atau rakit PC barebone dengan kombinasi RAM, SSD NVMe, dan komponen sesuai kebutuhan.',
                'badge_top' => 'STOK',
                'badge_value' => 'READY',
                'badge_bottom' => 'TERVERIFIKASI',
                'primary_cta_label' => 'Jelajahi Elektronik',
                'primary_cta_href' => route('catalog', ['category' => 'elektronik']),
                'secondary_cta_label' => 'Komponen PC',
                'secondary_cta_href' => route('catalog', ['category' => 'komponen-pc']),
                'theme' => 'cream',
            ],
        ];
    }

    /**
     * Four core trust & service guarantees shown below the hero and promo sections.
     *
     * @return list<array{icon: string, title: string, description: string}>
     */
    public static function servicePillars(): array
    {
        return [
            [
                'icon' => 'fa-solid fa-truck-fast',
                'title' => 'Pengiriman Cepat',
                'description' => 'Estimasi ongkir akurat ke seluruh Indonesia',
            ],
            [
                'icon' => 'fa-solid fa-shield-halved',
                'title' => 'Transaksi Aman',
                'description' => 'Verifikasi stok & pembayaran terproteksi',
            ],
            [
                'icon' => 'fa-solid fa-award',
                'title' => 'Produk Terkurasi',
                'description' => '100% produk asli dari toko terverifikasi',
            ],
            [
                'icon' => 'fa-solid fa-headset',
                'title' => 'Dukungan 24/7',
                'description' => 'Tim bantuan siap melayani kebutuhan Anda',
            ],
        ];
    }

    /**
     * Resolve icon and soft pastel palette for a category pill/card.
     *
     * @return array{icon: string, bg: string, color: string}
     */
    public static function categoryVisual(string $slug, int $index = 0): array
    {
        $map = [
            'fashion' => ['icon' => 'fa-solid fa-shirt', 'bg' => '#fef3c7', 'color' => '#b45309'],
            'kaos-atasan' => ['icon' => 'fa-solid fa-vest-patches', 'bg' => '#fce7f3', 'color' => '#be185d'],
            'elektronik' => ['icon' => 'fa-solid fa-headphones', 'bg' => '#e3f1e8', 'color' => '#165b33'],
            'laptop-komputer' => ['icon' => 'fa-solid fa-laptop', 'bg' => '#e0f2fe', 'color' => '#0369a1'],
            'komponen-pc' => ['icon' => 'fa-solid fa-microchip', 'bg' => '#ede9fe', 'color' => '#6d28d9'],
        ];

        if (isset($map[$slug])) {
            return $map[$slug];
        }

        $fallbacks = [
            ['icon' => 'fa-solid fa-bag-shopping', 'bg' => '#e3f1e8', 'color' => '#165b33'],
            ['icon' => 'fa-solid fa-box-open', 'bg' => '#fef3c7', 'color' => '#b45309'],
            ['icon' => 'fa-solid fa-tags', 'bg' => '#e0f2fe', 'color' => '#0369a1'],
            ['icon' => 'fa-solid fa-layer-group', 'bg' => '#fce7f3', 'color' => '#be185d'],
        ];

        return $fallbacks[$index % count($fallbacks)];
    }

    /**
     * Resolve rating, review count, and promo discount metadata for a product card.
     *
     * Only surfaces verified backend review and discount fields when supplied;
     * never invents synthetic ratings, review counts, or strikethrough discounts.
     *
     * @param  array<string, mixed>  $product
     * @return array{
     *     rating: float|null,
     *     reviews_count: int|null,
     *     discount_percent: int|null,
     *     compare_at_price: int|null,
     *     is_placeholder: bool,
     * }
     */
    public static function productCardMeta(array $product): array
    {
        $rating = isset($product['rating_avg']) && is_numeric($product['rating_avg'])
            ? round((float) $product['rating_avg'], 1)
            : null;

        $reviewsCount = isset($product['reviews_count']) && is_numeric($product['reviews_count'])
            ? max(0, (int) $product['reviews_count'])
            : null;

        $discountPercent = isset($product['discount_percent']) && is_numeric($product['discount_percent'])
            ? (int) $product['discount_percent']
            : null;

        $compareAtPrice = isset($product['compare_at_price']) && is_numeric($product['compare_at_price'])
            ? (int) $product['compare_at_price']
            : null;

        return [
            'rating' => $rating,
            'reviews_count' => $reviewsCount,
            'discount_percent' => $discountPercent,
            'compare_at_price' => $compareAtPrice,
            'is_placeholder' => false,
        ];
    }

    /**
     * Featured category and official store shortcuts for storefront landing.
     *
     * @return list<array{name: string, tagline: string, icon: string, href: string}>
     */
    public static function topBrands(): array
    {
        return [
            ['name' => 'Kaos & Atasan', 'tagline' => 'Fashion', 'icon' => 'fa-solid fa-shirt', 'href' => route('catalog', ['category' => 'kaos-atasan'])],
            ['name' => 'Laptop & Kerja', 'tagline' => 'Komputasi', 'icon' => 'fa-solid fa-laptop-code', 'href' => route('catalog', ['category' => 'laptop-komputer'])],
            ['name' => 'Komponen PC', 'tagline' => 'Rakitan', 'icon' => 'fa-solid fa-microchip', 'href' => route('catalog', ['category' => 'komponen-pc'])],
            ['name' => 'Elektronik', 'tagline' => 'Perangkat', 'icon' => 'fa-solid fa-headphones', 'href' => route('catalog', ['category' => 'elektronik'])],
            ['name' => 'Stok Tersedia', 'tagline' => 'Siap Kirim', 'icon' => 'fa-solid fa-box-open', 'href' => route('catalog', ['in_stock' => 1])],
            ['name' => 'Toko Utama ICL', 'tagline' => 'Official Store', 'icon' => 'fa-solid fa-store', 'href' => route('stores.show', 'toko-utama')],
        ];
    }

    /**
     * Customer testimonials shown on the storefront landing page when real reviews exist.
     *
     * @return list<array{name: string, initials: string, role: string, rating: int, quote: string}>
     */
    public static function testimonials(): array
    {
        return [];
    }
}
