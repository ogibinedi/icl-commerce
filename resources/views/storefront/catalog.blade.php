@extends('layouts.app')

@section('title', ($activeStore ? $activeStore->name.' - ' : '').'Katalog Produk - '.config('app.name', 'ICL Commerce'))

@push('head')
    <meta name="description" content="Jelajahi katalog produk lengkap dengan filter kategori dinamis dan stok terverifikasi di {{ config('app.name', 'ICL Commerce') }}.">
    <link rel="canonical" href="{{ $activeStore ? route('stores.show', $activeStore->slug) : route('catalog') }}">
@endpush

@section('content')
    @php
        $isShowcaseLanding = ! $activeStore
            && empty($filters['q'])
            && empty($filters['category'])
            && empty($filters['min_price'])
            && empty($filters['max_price'])
            && empty($filters['in_stock'])
            && empty($filters['attrs'])
            && (empty($filters['sort']) || $filters['sort'] === 'newest')
            && $paginator->currentPage() <= 1;

        $baseCatalogRoute = $activeStore ? route('stores.show', $activeStore->slug) : route('catalog');

        $filterableAttrs = collect();
        if ($selectedCategory) {
            $filterableAttrs = $selectedCategory->attributes->where('is_filterable', true);
        } else {
            foreach ($categories as $cat) {
                $filterableAttrs = $filterableAttrs->merge($cat->attributes->where('is_filterable', true));
                foreach ($cat->children as $child) {
                    $filterableAttrs = $filterableAttrs->merge($child->attributes->where('is_filterable', true));
                }
            }
            $filterableAttrs = $filterableAttrs->unique('code');
        }
    @endphp

    @if ($activeStore)
        <div class="icl-surface-card p-3 p-md-4 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: linear-gradient(125deg, #ffffff 0%, #eef5ee 100%);">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <div class="icl-brand-mark" style="width: 52px; height: 52px; font-size: 1.25rem;">
                    <i class="fa-solid fa-store"></i>
                </div>
                <div class="min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h1 class="h5 fw-bold mb-0 text-break">{{ $activeStore->name }}</h1>
                        <span class="badge bg-success-subtle text-primary rounded-pill fw-semibold">
                            <i class="fa-solid fa-circle-check me-1"></i>Toko Terverifikasi
                        </span>
                    </div>
                    @if ($activeStore->description)
                        <p class="small text-dark mb-1 mt-1" style="max-width: 64ch;">
                            {{ $activeStore->description }}
                        </p>
                    @endif
                    <div class="d-flex flex-wrap align-items-center gap-3 small text-secondary">
                        @if ($activeStore->address_line)
                            <span class="text-break">
                                <i class="fa-solid fa-location-dot text-primary me-1" aria-hidden="true"></i>
                                {{ $activeStore->address_line }}
                            </span>
                        @endif
                        @if ($activeStore->contact_email)
                            <span class="text-break">
                                <i class="fa-regular fa-envelope text-primary me-1" aria-hidden="true"></i>
                                {{ $activeStore->contact_email }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            <a href="{{ route('catalog') }}" class="btn btn-sm btn-outline-primary rounded-3 px-3">
                <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>
                Lihat Semua Toko
            </a>
        </div>
        @if ($activeStore->announcement_text)
            <div class="alert alert-success border-0 rounded-3 small d-flex align-items-center gap-2 mb-4" role="note">
                <i class="fa-solid fa-bullhorn flex-shrink-0" aria-hidden="true"></i>
                <span>{{ $activeStore->announcement_text }}</span>
            </div>
        @endif
    @elseif ($isShowcaseLanding)
        @include('storefront.partials.hero-carousel')
        @include('storefront.partials.landing-sections', ['categories' => $categories, 'products' => $products])
    @endif

    <section id="katalog-produk" aria-label="Katalog Produk">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 class="icl-section-heading mb-0">
                    @if ($selectedCategory)
                        {{ $selectedCategory->name }}
                    @elseif (! empty($filters['q']))
                        Hasil Pencarian: "{{ $filters['q'] }}"
                    @else
                        Katalog Produk Unggulan
                    @endif
                </h2>
                <p class="small text-secondary mb-0">
                    Menampilkan <strong class="text-dark tabular-nums">{{ $paginator->total() }}</strong> produk terverifikasi
                </p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <a
                    href="{{ $baseCatalogRoute }}"
                    class="btn btn-sm rounded-pill px-3 {{ empty($filters['category']) ? 'btn-primary' : 'btn-light border bg-white' }}"
                >
                    Semua Kategori
                </a>
                @foreach ($categories as $rootCat)
                    <a
                        href="{{ $activeStore ? route('stores.show', array_merge(['slug' => $activeStore->slug], request()->except('page'), ['category' => $rootCat->slug])) : route('catalog', array_merge(request()->except('page'), ['category' => $rootCat->slug])) }}"
                        class="btn btn-sm rounded-pill px-3 {{ ($filters['category'] ?? '') === $rootCat->slug ? 'btn-primary' : 'btn-light border bg-white' }}"
                    >
                        {{ $rootCat->name }}
                    </a>
                    @foreach ($rootCat->children as $childCat)
                        <a
                            href="{{ $activeStore ? route('stores.show', array_merge(['slug' => $activeStore->slug], request()->except('page'), ['category' => $childCat->slug])) : route('catalog', array_merge(request()->except('page'), ['category' => $childCat->slug])) }}"
                            class="btn btn-sm rounded-pill px-3 {{ ($filters['category'] ?? '') === $childCat->slug ? 'btn-primary' : 'btn-light border bg-white' }}"
                        >
                            {{ $childCat->name }}
                        </a>
                    @endforeach
                @endforeach
            </div>
        </div>

        <div class="row g-3 g-lg-4">
            <aside class="col-12 col-lg-3 col-xl-2">
                <div class="icl-filter-card p-3 p-lg-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="fw-bold small text-dark d-inline-flex align-items-center gap-2">
                            <span class="rounded-circle bg-success-subtle text-primary d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px;">
                                <i class="fa-solid fa-sliders"></i>
                            </span>
                            Filter Produk
                        </span>
                        <button
                            class="btn btn-sm btn-outline-primary rounded-3 d-lg-none"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#catalogFilterCollapse"
                        >
                            Ubah Filter
                        </button>
                    </div>

                    <div id="catalogFilterCollapse" class="collapse d-lg-block">
                        <form method="GET" action="{{ $baseCatalogRoute }}">
                            @if (! empty($filters['q']))
                                <input type="hidden" name="q" value="{{ $filters['q'] }}">
                            @endif
                            @if (! empty($filters['category']))
                                <input type="hidden" name="category" value="{{ $filters['category'] }}">
                            @endif

                            <div class="mb-3">
                                <label for="sortSelect" class="form-label small fw-semibold mb-1">Urutkan</label>
                                <select id="sortSelect" name="sort" class="form-select form-select-sm">
                                    <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                                    <option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>Harga Terendah</option>
                                    <option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>Harga Tertinggi</option>
                                    <option value="name_asc" @selected(($filters['sort'] ?? '') === 'name_asc')>Nama A-Z</option>
                                </select>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label for="minPrice" class="form-label small fw-semibold mb-1">Min Harga</label>
                                    <input id="minPrice" type="number" min="0" name="min_price" value="{{ $filters['min_price'] ?? '' }}" class="form-control form-control-sm tabular-nums" placeholder="0">
                                </div>
                                <div class="col-6">
                                    <label for="maxPrice" class="form-label small fw-semibold mb-1">Maks Harga</label>
                                    <input id="maxPrice" type="number" min="0" name="max_price" value="{{ $filters['max_price'] ?? '' }}" class="form-control form-control-sm tabular-nums" placeholder="-">
                                </div>
                            </div>

                            @foreach ($filterableAttrs as $attr)
                                <div class="mb-3 border-top pt-3">
                                    <div class="small fw-semibold mb-1">{{ $attr->name }}</div>
                                    @php
                                        $activeVal = data_get($filters, 'attrs.'.$attr->code);
                                    @endphp
                                    <select name="attrs[{{ $attr->code }}]" class="form-select form-select-sm">
                                        <option value="">Semua {{ $attr->name }}</option>
                                        @foreach ($attr->options as $opt)
                                            <option value="{{ $opt->code }}" @selected($activeVal === $opt->code)>
                                                {{ $opt->value }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach

                            <div class="form-check mb-3 border-top pt-3">
                                <input
                                    id="inStockOnly"
                                    type="checkbox"
                                    name="in_stock"
                                    value="1"
                                    class="form-check-input"
                                    @checked(! empty($filters['in_stock']))
                                >
                                <label for="inStockOnly" class="form-check-label small fw-medium">Hanya stok tersedia</label>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-sm rounded-3 py-2 fw-semibold">
                                    Terapkan Filter
                                </button>
                                <a href="{{ $baseCatalogRoute }}" class="btn btn-light border btn-sm rounded-3">
                                    Reset Filter
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </aside>

            <section class="col-12 col-lg-9 col-xl-10">
                @if (count($products) === 0)
                    <div class="icl-surface-card p-5 text-center text-secondary">
                        <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 64px; height: 64px;">
                            <i class="fa-solid fa-box-open fa-xl text-primary"></i>
                        </div>
                        <h3 class="h6 fw-bold text-dark mb-1">Produk belum ditemukan</h3>
                        <p class="small mb-3">Belum ada produk yang sesuai dengan kombinasi filter atau pencarian saat ini.</p>
                        <a href="{{ $baseCatalogRoute }}" class="btn btn-sm btn-primary rounded-3 px-4">
                            Tampilkan Semua Produk
                        </a>
                    </div>
                @else
                    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 row-cols-xxl-5 g-3">
                        @foreach ($products as $product)
                            <div class="col">
                                <x-product-card :product="$product" :eager="$loop->index < 3" />
                            </div>
                        @endforeach
                    </div>

                    @if ($paginator->hasPages())
                        <div class="mt-4 d-flex justify-content-center">
                            {{ $paginator->withQueryString()->links('pagination::bootstrap-5') }}
                        </div>
                    @endif
                @endif
            </section>
        </div>
    </section>

    @if ($isShowcaseLanding)
        @include('storefront.partials.landing-footer-sections')
    @endif
@endsection
