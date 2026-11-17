@extends('layouts.app')

@section('title', ($activeStore ? $activeStore->name.' - ' : '').'Katalog Produk - '.config('app.name', 'ICL Commerce'))

@push('head')
    <meta name="description" content="Jelajahi katalog produk lengkap dengan filter kategori dinamis dan stok terverifikasi di {{ config('app.name', 'ICL Commerce') }}.">
    <link rel="canonical" href="{{ $activeStore ? route('stores.show', $activeStore->slug) : route('catalog') }}">
@endpush

@section('content')
    @if ($activeStore)
        <div class="bg-white border rounded p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h1 class="h5 fw-bold mb-1">
                    <i class="fa-solid fa-store text-primary me-1"></i>
                    {{ $activeStore->name }}
                </h1>
                @if ($activeStore->address_line)
                    <div class="small text-secondary">
                        <i class="fa-solid fa-location-dot me-1"></i>
                        {{ $activeStore->address_line }}
                    </div>
                @endif
            </div>
            <a href="{{ route('catalog') }}" class="btn btn-sm btn-outline-secondary">
                Lihat Semua Toko
            </a>
        </div>
    @endif

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a
            href="{{ $activeStore ? route('stores.show', $activeStore->slug) : route('catalog') }}"
            class="btn btn-sm {{ empty($filters['category']) ? 'btn-primary' : 'btn-outline-secondary bg-white' }}"
        >
            Semua Kategori
        </a>
        @foreach ($categories as $rootCat)
            <a
                href="{{ route('catalog', array_merge(request()->except('page'), ['category' => $rootCat->slug])) }}"
                class="btn btn-sm {{ ($filters['category'] ?? '') === $rootCat->slug ? 'btn-primary' : 'btn-outline-secondary bg-white' }}"
            >
                {{ $rootCat->name }}
            </a>
            @foreach ($rootCat->children as $childCat)
                <a
                    href="{{ route('catalog', array_merge(request()->except('page'), ['category' => $childCat->slug])) }}"
                    class="btn btn-sm {{ ($filters['category'] ?? '') === $childCat->slug ? 'btn-primary' : 'btn-outline-secondary bg-white' }}"
                >
                    {{ $childCat->name }}
                </a>
            @endforeach
        @endforeach
    </div>

    @php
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

    <div class="row g-3">
        <aside class="col-12 col-lg-3">
            <div class="bg-white border rounded p-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-semibold small">
                        <i class="fa-solid fa-filter me-1"></i>
                        Filter Produk
                    </span>
                    <button
                        class="btn btn-sm btn-outline-secondary d-lg-none"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#catalogFilterCollapse"
                    >
                        Ubah Filter
                    </button>
                </div>

                <div id="catalogFilterCollapse" class="collapse d-lg-block">
                    <form method="GET" action="{{ $activeStore ? route('stores.show', $activeStore->slug) : route('catalog') }}">
                        @if (! empty($filters['q']))
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        @endif
                        @if (! empty($filters['category']))
                            <input type="hidden" name="category" value="{{ $filters['category'] }}">
                        @endif

                        <div class="mb-3">
                            <label for="sortSelect" class="form-label small fw-medium mb-1">Urutkan</label>
                            <select id="sortSelect" name="sort" class="form-select form-select-sm">
                                <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                                <option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>Harga Terendah</option>
                                <option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>Harga Tertinggi</option>
                                <option value="name_asc" @selected(($filters['sort'] ?? '') === 'name_asc')>Nama A-Z</option>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="minPrice" class="form-label small fw-medium mb-1">Min Harga</label>
                                <input id="minPrice" type="number" min="0" name="min_price" value="{{ $filters['min_price'] ?? '' }}" class="form-control form-control-sm tabular-nums" placeholder="0">
                            </div>
                            <div class="col-6">
                                <label for="maxPrice" class="form-label small fw-medium mb-1">Maks Harga</label>
                                <input id="maxPrice" type="number" min="0" name="max_price" value="{{ $filters['max_price'] ?? '' }}" class="form-control form-control-sm tabular-nums" placeholder="-">
                            </div>
                        </div>

                        @foreach ($filterableAttrs as $attr)
                            <div class="mb-3 border-top pt-2">
                                <div class="small fw-medium mb-1">{{ $attr->name }}</div>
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

                        <div class="form-check mb-3">
                            <input
                                id="inStockOnly"
                                type="checkbox"
                                name="in_stock"
                                value="1"
                                class="form-check-input"
                                @checked(! empty($filters['in_stock']))
                            >
                            <label for="inStockOnly" class="form-check-label small">Hanya stok tersedia</label>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                            <a href="{{ $activeStore ? route('stores.show', $activeStore->slug) : route('catalog') }}" class="btn btn-outline-secondary btn-sm">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </aside>

        <section class="col-12 col-lg-9">
            <div class="d-flex justify-content-between align-items-center mb-3 small text-secondary">
                <span>
                    Menampilkan <strong class="text-dark tabular-nums">{{ $paginator->total() }}</strong> produk
                    @if (! empty($filters['q']))
                        untuk "<strong class="text-dark">{{ $filters['q'] }}</strong>"
                    @endif
                </span>
            </div>

            @if (count($products) === 0)
                <div class="bg-white border rounded p-5 text-center text-secondary">
                    <i class="fa-solid fa-box-open fa-2x mb-2 d-block"></i>
                    <p class="mb-2">Belum ada produk yang sesuai dengan filter saat ini.</p>
                    <a href="{{ route('catalog') }}" class="btn btn-sm btn-outline-primary">Tampilkan Semua Produk</a>
                </div>
            @else
                <div class="row row-cols-2 row-cols-md-3 g-3">
                    @foreach ($products as $product)
                        <div class="col">
                            <x-product-card :product="$product" :eager="$loop->index < 2" />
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
@endsection
