@props(['product', 'eager' => false])

@php
    $detailUrl = ! empty($product['store']['slug'])
        ? route('stores.products.show', [$product['store']['slug'], $product['slug']])
        : route('products.show', $product['slug']);
@endphp

<article class="card h-100 border product-card">
    <a href="{{ $detailUrl }}" class="text-decoration-none text-dark d-flex flex-column h-100">
        <div class="product-card-img-wrap border-bottom d-flex align-items-center justify-content-center">
            @if (! empty($product['thumbnail_url']))
                <img
                    src="{{ $product['thumbnail_url'] }}"
                    alt="{{ $product['name'] }}"
                    class="product-card-img"
                    width="300"
                    height="300"
                    @if ($eager) fetchpriority="high" @else loading="lazy" @endif
                >
            @else
                <div class="text-secondary small text-center p-3">
                    <i class="fa-regular fa-image fa-lg d-block mb-1"></i>
                    <span>Tanpa Foto</span>
                </div>
            @endif
        </div>

        <div class="card-body p-2 p-sm-3 d-flex flex-column flex-grow-1">
            <div class="small text-secondary mb-1">
                {{ $product['category']['name'] ?? 'Katalog' }}
            </div>

            <h2 class="h6 fw-medium mb-2 line-clamp-2">{{ $product['name'] }}</h2>

            <div class="mt-auto">
                <div class="fw-bold text-primary tabular-nums">
                    {{ \App\Support\Money::formatIdr((int) $product['price_min']) }}
                    @if (($product['price_max'] ?? 0) > ($product['price_min'] ?? 0))
                        <span class="small fw-normal text-secondary">
                            - {{ \App\Support\Money::formatIdr((int) $product['price_max']) }}
                        </span>
                    @endif
                </div>

                <div class="d-flex align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
                    <span class="text-secondary text-truncate">
                        <i class="fa-solid fa-store me-1"></i>
                        {{ $product['store']['name'] ?? '-' }}
                    </span>
                    <span class="{{ ! empty($product['in_stock']) ? 'text-success' : 'text-danger' }} fw-medium text-nowrap">
                        {{ ! empty($product['in_stock']) ? 'Tersedia' : 'Habis' }}
                    </span>
                </div>
            </div>
        </div>
    </a>
</article>
