<?php

namespace App\Support;

final class StorefrontShowcase
{
    /**
     * Curated hero slides for the storefront landing carousel.
     *
     * TODO: Replace static slides with a managed Banners/Campaigns module in future phases.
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
     *     promo_code: string,
     * }>
     */
    public static function heroSlides(): array
    {
        return [
            [
                'eyebrow' => 'KOLEKSI PILIHAN 2026',
                'title_prefix' => 'Tingkatkan Gaya',
                'title_highlight' => 'Keseharian Anda',
                'subtitle' => 'Temukan kurasi fashion harian, laptop kerja, dan komponen PC terverifikasi dari toko tepercaya dengan harga transparan.',
                'badge_top' => 'HEMAT HINGGA',
                'badge_value' => '50%',
                'badge_bottom' => 'PILIHAN',
                'primary_cta_label' => 'Belanja Sekarang',
                'primary_cta_href' => '#katalog-produk',
                'secondary_cta_label' => 'Lihat Promo',
                'secondary_cta_href' => '#promo-hari-ini',
                'theme' => 'sage',
                'promo_code' => 'WELCOME20',
            ],
            [
                'eyebrow' => 'PERANGKAT & RAKITAN PC',
                'title_prefix' => 'Performa Andal',
                'title_highlight' => 'Harga Bersahabat',
                'subtitle' => 'Pilih laptop siap pakai atau rakit PC barebone dengan kombinasi RAM, SSD NVMe, dan monitor sesuai kebutuhan.',
                'badge_top' => 'STOK',
                'badge_value' => 'READY',
                'badge_bottom' => 'GARANSI',
                'primary_cta_label' => 'Jelajahi Elektronik',
                'primary_cta_href' => route('catalog', ['category' => 'elektronik']),
                'secondary_cta_label' => 'Komponen PC',
                'secondary_cta_href' => route('catalog', ['category' => 'komponen-pc']),
                'theme' => 'cream',
                'promo_code' => 'TECHDEAL',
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
     * Uses real backend fields when present, otherwise deterministic preview placeholders
     * until Reviews and Promotions modules are implemented in upcoming phases.
     *
     * @param  array<string, mixed>  $product
     * @return array{
     *     rating: float,
     *     reviews_count: int,
     *     discount_percent: int|null,
     *     compare_at_price: int|null,
     *     is_placeholder: bool,
     * }
     */
    public static function productCardMeta(array $product): array
    {
        $hasRealRating = isset($product['rating_avg']);
        $hasRealDiscount = isset($product['discount_percent']) || isset($product['compare_at_price']);

        $seed = abs((int) ($product['id'] ?? crc32((string) ($product['slug'] ?? 'item'))));
        $rating = $hasRealRating
            ? round((float) $product['rating_avg'], 1)
            : round(4.6 + (($seed % 4) * 0.1), 1);

        $reviewsCount = isset($product['reviews_count'])
            ? (int) $product['reviews_count']
            : 28 + (($seed * 17) % 140);

        $priceMin = (int) ($product['price_min'] ?? 0);
        $discountPercent = null;
        $compareAtPrice = null;

        if ($hasRealDiscount) {
            $discountPercent = isset($product['discount_percent']) ? (int) $product['discount_percent'] : null;
            $compareAtPrice = isset($product['compare_at_price']) ? (int) $product['compare_at_price'] : null;
        } elseif ($priceMin > 0 && ($seed % 3) !== 0) {
            $presets = [15, 20, 25, 30];
            $discountPercent = $presets[$seed % count($presets)];
            $rawCompare = (int) round(($priceMin * 100) / (100 - $discountPercent));
            $step = $rawCompare >= 1000000 ? 10000 : 1000;
            $compareAtPrice = (int) (ceil($rawCompare / $step) * $step);
        }

        return [
            'rating' => $rating,
            'reviews_count' => $reviewsCount,
            'discount_percent' => $discountPercent,
            'compare_at_price' => $compareAtPrice,
            'is_placeholder' => ! ($hasRealRating && $hasRealDiscount),
        ];
    }

    /**
     * Featured partner brands strip for storefront landing.
     *
     * TODO: Replace with managed Brands taxonomy once brand entities are added.
     *
     * @return list<array{name: string, tagline: string, icon: string}>
     */
    public static function topBrands(): array
    {
        return [
            ['name' => 'NUSATECH', 'tagline' => 'Komputasi', 'icon' => 'fa-solid fa-laptop-code'],
            ['name' => 'URBANWEAVE', 'tagline' => 'Apparel', 'icon' => 'fa-solid fa-shirt'],
            ['name' => 'SILENTGEAR', 'tagline' => 'Periferal', 'icon' => 'fa-solid fa-computer-mouse'],
            ['name' => 'COREPARTS', 'tagline' => 'Komponen PC', 'icon' => 'fa-solid fa-microchip'],
            ['name' => 'VIVIDVIEW', 'tagline' => 'Display', 'icon' => 'fa-solid fa-display'],
            ['name' => 'TOKO UTAMA', 'tagline' => 'Official Store', 'icon' => 'fa-solid fa-store'],
        ];
    }

    /**
     * Customer testimonials shown on the storefront landing page.
     *
     * TODO: Replace with verified order reviews when Reviews module ships.
     *
     * @return list<array{name: string, initials: string, role: string, rating: int, quote: string}>
     */
    public static function testimonials(): array
    {
        return [
            [
                'name' => 'Rani Pratama',
                'initials' => 'RP',
                'role' => 'Pembeli Terverifikasi',
                'rating' => 5,
                'quote' => 'Kualitas produk sesuai deskripsi dan pengiriman cepat. Pilihan varian warna serta ukuran kaos sangat jelas.',
            ],
            [
                'name' => 'Bagus Santoso',
                'initials' => 'BS',
                'role' => 'Pembeli Terverifikasi',
                'rating' => 5,
                'quote' => 'Fitur rakit PC barebone dengan pilihan RAM dan SSD terpisah sangat membantu, stok langsung terpantau.',
            ],
            [
                'name' => 'Nadia Putri',
                'initials' => 'NP',
                'role' => 'Pembeli Terverifikasi',
                'rating' => 5,
                'quote' => 'Tampilan katalog rapi dan mudah dicari lewat filter kategori. Pengalaman belanja terasa nyaman di HP maupun laptop.',
            ],
        ];
    }
}
