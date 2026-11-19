<?php

namespace Tests\Unit\Support;

use App\Support\StorefrontShowcase;
use Tests\TestCase;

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

    public function test_product_card_meta_does_not_fabricate_ratings_or_discounts_when_absent(): void
    {
        $product = [
            'id' => 7,
            'slug' => 'demo-item',
            'price_min' => 89000,
        ];

        $meta = StorefrontShowcase::productCardMeta($product);

        $this->assertFalse($meta['is_placeholder']);
        $this->assertNull($meta['rating']);
        $this->assertNull($meta['reviews_count']);
        $this->assertNull($meta['discount_percent']);
        $this->assertNull($meta['compare_at_price']);
    }

    public function test_showcase_does_not_publish_fabricated_promo_codes_or_testimonials(): void
    {
        $this->assertSame([], StorefrontShowcase::testimonials());

        foreach (StorefrontShowcase::heroSlides() as $slide) {
            $this->assertArrayNotHasKey('promo_code', $slide);
        }
    }

    public function test_category_visual_maps_known_and_unknown_slugs(): void
    {
        $fashion = StorefrontShowcase::categoryVisual('fashion');
        $fallback = StorefrontShowcase::categoryVisual('kategori-baru-lainnya', 1);

        $this->assertSame('fa-solid fa-shirt', $fashion['icon']);
        $this->assertSame('fa-solid fa-box-open', $fallback['icon']);
    }
}
