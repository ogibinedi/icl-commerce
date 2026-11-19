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
        data-vue-props="{{ json_encode(['product' => $product]) }}"
    >
        <div class="icl-surface-card p-4">
            <h1 class="h4 fw-bold mb-2">{{ $product['name'] }}</h1>
            <div class="fs-4 fw-bold text-primary tabular-nums mb-2">
                {{ \App\Support\Money::formatIdr((int) $product['price_min']) }}
            </div>
            <p class="text-secondary mb-0">{{ $product['description'] ?? '' }}</p>
        </div>
    </div>
@endsection
