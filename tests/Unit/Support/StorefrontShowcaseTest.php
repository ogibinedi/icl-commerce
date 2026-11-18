<?php

namespace Tests\Unit\Support;

use App\Support\StorefrontShowcase;
use PHPUnit\Framework\TestCase;

class StorefrontShowcaseTest extends TestCase
{
    public function test_product_card_meta_prefers_real_backend_fields_when_present(): void
    {
        $product = [
            'id' => 10,
            'slug' => 'custom-item',
            'price_min' => 100000,
            'rating_avg' => 4.9,
            'reviews_count' => 84,
            'discount_percent' => 12,
            'compare_at_price' => 115000,
        ];

        $meta = StorefrontShowcase::productCardMeta($product);

        $this->assertSame(4.9, $meta['rating']);
        $this->assertSame(84, $meta['reviews_count']);
        $this->assertSame(12, $meta['discount_percent']);
        $this->assertSame(115000, $meta['compare_at_price']);
        $this->assertFalse($meta['is_placeholder']);
    }

    public function test_product_card_meta_falls_back_to_deterministic_preview_data(): void
    {
        $product = [
            'id' => 7,
            'slug' => 'demo-item',
            'price_min' => 89000,
        ];

        $first = StorefrontShowcase::productCardMeta($product);
        $second = StorefrontShowcase::productCardMeta($product);

        $this->assertSame($first, $second);
        $this->assertTrue($first['is_placeholder']);
        $this->assertGreaterThanOrEqual(4.6, $first['rating']);
        $this->assertGreaterThan(0, $first['reviews_count']);
        $this->assertNotNull($first['discount_percent']);
        $this->assertGreaterThan(89000, $first['compare_at_price']);
    }

    public function test_category_visual_maps_known_and_unknown_slugs(): void
    {
        $fashion = StorefrontShowcase::categoryVisual('fashion');
        $fallback = StorefrontShowcase::categoryVisual('kategori-baru-lainnya', 1);

        $this->assertSame('fa-solid fa-shirt', $fashion['icon']);
        $this->assertSame('fa-solid fa-box-open', $fallback['icon']);
    }
}
