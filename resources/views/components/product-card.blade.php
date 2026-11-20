@props(['product', 'eager' => false, 'badgeStyle' => 'promo'])

@php
    $detailUrl = ! empty($product['store']['slug'])
        ? route('stores.products.show', [$product['store']['slug'], $product['slug']])
        : route('products.show', $product['slug']);

    $meta = \App\Support\StorefrontShowcase::productCardMeta($product);
    $fullStars = $meta['rating'] !== null ? (int) floor($meta['rating']) : 0;
    $hasHalfStar = $meta['rating'] !== null && ($meta['rating'] - $fullStars) >= 0.4;
@endphp

<article {{ $attributes->merge(['class' => 'card h-100 product-card']) }}>
    <div class="product-card-img-wrap border-bottom">
        @if ($meta['discount_percent'])
            <span class="icl-badge-discount {{ $badgeStyle === 'deal' ? 'is-deal' : 'is-promo' }}">
                {{ $badgeStyle === 'deal' ? 'Hemat '.$meta['discount_percent'].'%' : '-'.$meta['discount_percent'].'%' }}
            </span>
        @endif

        <button
            type="button"
            class="icl-wishlist-btn"
            data-wishlist-toggle="{{ $product['id'] ?? $product['slug'] }}"
            data-wishlist-name="{{ $product['name'] }}"
            aria-label="Simpan {{ $product['name'] }} ke wishlist"
            aria-pressed="false"
        >
            <i class="fa-regular fa-heart"></i>
        </button>

        <a href="{{ $detailUrl }}" class="d-flex align-items-center justify-content-center w-100 h-100 text-decoration-none">
            @if (! empty($product['thumbnail_url']))
                <img
                    src="{{ $product['thumbnail_url'] }}"
                    alt="{{ $product['name'] }}"
                    class="product-card-img"
                    width="300"
                    height="300"
                    data-fallback-placeholder="1"
                    @if ($eager) fetchpriority="high" @else loading="lazy" @endif
                >
            @else
                <div class="text-secondary small text-center p-3">
                    <i class="fa-regular fa-image fa-lg d-block mb-1"></i>
                    <span>Tanpa Foto</span>
                </div>
            @endif
        </a>
    </div>

    <a href="{{ $detailUrl }}" class="card-body p-2 p-sm-3 d-flex flex-column flex-grow-1 text-decoration-none text-dark min-w-0">
        <div class="small text-secondary mb-1 text-truncate">
            {{ $product['category']['name'] ?? 'Katalog' }}
        </div>

        <h2 class="h6 fw-semibold mb-2 line-clamp-2 text-break">{{ $product['name'] }}</h2>

        <div class="mt-auto">
            <div class="d-flex flex-wrap align-items-baseline gap-1 column-gap-2">
                <span class="fw-bold text-primary tabular-nums fs-6">
                    {{ \App\Support\Money::formatIdr((int) $product['price_min']) }}
                </span>
                @if (($product['price_max'] ?? 0) > ($product['price_min'] ?? 0))
                    <span class="small fw-normal text-secondary tabular-nums">
                        - {{ \App\Support\Money::formatIdr((int) $product['price_max']) }}
                    </span>
                @elseif ($meta['compare_at_price'] && $meta['compare_at_price'] > ($product['price_min'] ?? 0))
                    <span class="icl-price-compare tabular-nums">
                        {{ \App\Support\Money::formatIdr((int) $meta['compare_at_price']) }}
                    </span>
                @endif
            </div>

            @if ($meta['rating'] !== null)
                <div class="d-flex align-items-center gap-1 mt-1" aria-label="Rating {{ $meta['rating'] }} dari 5">
                    <span class="icl-rating-stars" aria-hidden="true">
                        @for ($s = 1; $s <= 5; $s++)
                            @if ($s <= $fullStars)
                                <i class="fa-solid fa-star"></i>
                            @elseif ($s === $fullStars + 1 && $hasHalfStar)
                                <i class="fa-solid fa-star-half-stroke"></i>
                            @else
                                <i class="fa-regular fa-star"></i>
                            @endif
                        @endfor
                    </span>
                    @if ($meta['reviews_count'] !== null)
                        <span class="small text-secondary tabular-nums" style="font-size: 0.75rem;">
                            ({{ $meta['reviews_count'] }})
                        </span>
                    @endif
                </div>
            @endif

            <div class="d-flex align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
                <span class="text-secondary text-truncate min-w-0">
                    <i class="fa-solid fa-store me-1 text-primary"></i>
                    {{ $product['store']['name'] ?? '-' }}
                </span>
                <span class="badge rounded-pill flex-shrink-0 {{ ! empty($product['in_stock']) ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} fw-semibold text-nowrap">
                    {{ ! empty($product['in_stock']) ? 'Tersedia' : 'Habis' }}
                </span>
            </div>
        </div>
    </a>
</article>
