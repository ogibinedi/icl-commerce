@extends('layouts.app')

@section('title', $product['name'].' - '.config('app.name', 'ICL Commerce'))
@section('body_class', 'has-sticky-mobile-cta')

@push('head')
    @php
        $metaDesc = \Illuminate\Support\Str::limit(strip_tags((string) ($product['description'] ?: $product['name'])), 155);
    @endphp
    <meta name="description" content="{{ $metaDesc }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $product['name'] }}">
    <meta property="og:description" content="{{ $metaDesc }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    @if ($primaryImageUrl)
        <meta property="og:image" content="{{ $primaryImageUrl }}">
    @endif
    <meta property="product:price:amount" content="{{ $product['price_min'] }}">
    <meta property="product:price:currency" content="{{ $product['currency'] }}">
    <script type="application/ld+json">@json($schemaJsonLd)</script>
@endpush

@section('content')
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small bg-white border rounded-3 px-3 py-2 d-flex flex-wrap mb-0">
            <li class="breadcrumb-item">
                <a href="{{ route('home') }}" class="text-decoration-none text-secondary">Beranda</a>
            </li>
            @if (! empty($product['category']['slug']))
                <li class="breadcrumb-item">
                    <a href="{{ route('catalog', ['category' => $product['category']['slug']]) }}" class="text-decoration-none text-secondary">
                        {{ $product['category']['name'] }}
                    </a>
                </li>
            @endif
            <li class="breadcrumb-item active text-primary fw-semibold text-break" aria-current="page">{{ $product['name'] }}</li>
        </ol>
    </nav>

    <div
        data-vue-component="product-detail-workbench"
        data-vue-props="{{ json_encode([
            'product' => $product,
            'reviewsSummary' => $reviewsSummary ?? ['rating_avg' => null, 'reviews_count' => 0, 'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]],
            'policyPages' => $policyPages ?? [],
            'isAuthenticated' => $isAuthenticated ?? false,
            'loginUrl' => $loginUrl ?? route('login'),
        ]) }}"
    >
        <div class="icl-surface-card p-4">
            @if (empty($product['images']))
                <div class="text-secondary small mb-2">Tanpa Foto</div>
            @endif
            <h1 class="h4 fw-bold mb-2">{{ $product['name'] }}</h1>
            <div class="fs-4 fw-bold text-primary tabular-nums mb-2">
                {{ \App\Support\Money::formatIdr((int) $product['price_min']) }}
            </div>
            @if (! empty($product['store']['name']))
                <div class="small text-secondary mb-2">
                    Penjual: {{ $product['store']['name'] }}
                </div>
            @endif
            <p class="text-secondary mb-3">{{ $product['description'] ?? '' }}</p>
            @if (! empty($policyPages))
                <div class="d-flex flex-wrap gap-3 small border-top pt-3">
                    @foreach ($policyPages as $policy)
                        <a href="{{ $policy['url'] }}" class="text-decoration-none text-primary">
                            {{ $policy['title'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    @if (! empty($recommendedProducts))
        <section class="mt-5" aria-labelledby="pdp-recommended-heading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 id="pdp-recommended-heading" class="h5 fw-bold text-dark mb-0">
                        Produk yang Mungkin Anda Suka
                    </h2>
                    <p class="small text-secondary mb-0">
                        Pilihan sejenis dan produk aktif terlaris yang tersedia di etalase
                    </p>
                </div>
                <a href="{{ route('catalog') }}" class="btn btn-sm btn-outline-primary rounded-3 px-3">
                    Lihat Semua Katalog
                </a>
            </div>
            <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
                @foreach ($recommendedProducts as $recProduct)
                    <div class="col">
                        <x-product-card :product="$recProduct" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if (! empty($moreFromStoreProducts))
        <section class="mt-5" aria-labelledby="pdp-store-more-heading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 id="pdp-store-more-heading" class="h5 fw-bold text-dark mb-0">
                        Lainnya dari {{ $product['store']['name'] ?? 'Toko Ini' }}
                    </h2>
                    <p class="small text-secondary mb-0">
                        Hemat ongkos kirim dengan menggabungkan produk dari toko yang sama
                    </p>
                </div>
                @if (! empty($product['store']['slug']))
                    <a href="{{ route('stores.show', $product['store']['slug']) }}" class="btn btn-sm btn-outline-primary rounded-3 px-3">
                        Kunjungi Toko
                    </a>
                @endif
            </div>
            <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
                @foreach ($moreFromStoreProducts as $storeProduct)
                    <div class="col">
                        <x-product-card :product="$storeProduct" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
