@php
    $servicePillars = \App\Support\StorefrontShowcase::servicePillars();
    $flatCategoryCards = collect();
    foreach ($categories as $rootCat) {
        $flatCategoryCards->push($rootCat);
        foreach ($rootCat->children as $childCat) {
            $flatCategoryCards->push($childCat);
        }
    }
    $dealProducts = collect($products)->filter(fn ($p) => ! empty($p['in_stock']))->take(5);
@endphp

<section class="icl-trust-strip p-3 p-md-4 mb-4" aria-label="Keunggulan Layanan">
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
        @foreach ($servicePillars as $pillar)
            <div class="col">
                <div class="d-flex align-items-center gap-3">
                    <div class="icl-trust-icon">
                        <i class="{{ $pillar['icon'] }}"></i>
                    </div>
                    <div>
                        <div class="fw-bold small text-dark">{{ $pillar['title'] }}</div>
                        <div class="text-secondary" style="font-size: 0.78rem;">{{ $pillar['description'] }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>

@if ($flatCategoryCards->isNotEmpty())
    <section class="mb-4" aria-label="Jelajahi Kategori">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h2 class="icl-section-heading mb-0">Jelajahi Kategori</h2>
            <a href="#katalog-produk" class="icl-section-link">
                <span>Lihat Semua</span>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <div class="row row-cols-3 row-cols-sm-4 row-cols-md-5 row-cols-lg-6 g-2 g-md-3">
            @foreach ($flatCategoryCards->take(6) as $catItem)
                @php
                    $visual = \App\Support\StorefrontShowcase::categoryVisual($catItem->slug, $loop->index);
                @endphp
                <div class="col">
                    <a
                        href="{{ route('catalog', ['category' => $catItem->slug]) }}"
                        class="icl-category-tile"
                    >
                        <div
                            class="icl-category-circle"
                            style="background-color: {{ $visual['bg'] }}; color: {{ $visual['color'] }};"
                        >
                            <i class="{{ $visual['icon'] }}"></i>
                        </div>
                        <span class="small fw-semibold text-dark lh-sm">{{ $catItem->name }}</span>
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endif

@if ($dealProducts->isNotEmpty())
    <section id="produk-siap-kirim" class="mb-4" aria-label="Produk Siap Kirim">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h2 class="icl-section-heading mb-0">Produk Siap Kirim</h2>
                <span class="badge bg-success-subtle text-primary rounded-pill fw-semibold">Stok Tersedia</span>
            </div>

            <div class="d-flex align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm btn-light border rounded-circle d-none d-md-inline-flex align-items-center justify-content-center"
                    style="width: 32px; height: 32px;"
                    data-rail-target="dealsHorizontalRail"
                    data-rail-dir="prev"
                    aria-label="Geser daftar ke kiri"
                >
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <button
                    type="button"
                    class="btn btn-sm btn-light border rounded-circle d-none d-md-inline-flex align-items-center justify-content-center"
                    style="width: 32px; height: 32px;"
                    data-rail-target="dealsHorizontalRail"
                    data-rail-dir="next"
                    aria-label="Geser daftar ke kanan"
                >
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
                <a href="{{ route('catalog', ['in_stock' => 1]) }}" class="icl-section-link ms-1">
                    <span>Semua Produk</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <div id="dealsHorizontalRail" class="icl-deals-rail">
            @foreach ($dealProducts as $dealProduct)
                <x-product-card :product="$dealProduct" :eager="$loop->index < 2" />
            @endforeach
        </div>
    </section>
@endif

<section class="mb-5" aria-label="Sorotan Fitur Belanja">
    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="icl-promo-card is-summer h-100 d-flex align-items-center justify-content-between gap-3">
                <div class="min-w-0">
                    <span class="badge bg-white text-primary border rounded-pill mb-2 px-3 py-1 fw-semibold">
                        Rakit Fleksibel
                    </span>
                    <h3 class="h4 fw-bold text-dark mb-1">Kombinasi Varian &amp; Add-on</h3>
                    <p class="small text-secondary mb-3">Pilih varian ukuran, warna, atau modul RAM dan SSD terpisah sesuai stok toko.</p>
                    <a href="{{ route('catalog', ['category' => 'komponen-pc']) }}" class="btn btn-primary btn-sm rounded-3 px-3 py-2 fw-semibold">
                        Jelajahi Komponen PC <i class="fa-solid fa-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="d-none d-sm-flex align-items-center justify-content-center rounded-circle bg-white shadow-sm flex-shrink-0" style="width: 108px; height: 108px; color: #165b33;">
                    <i class="fa-solid fa-cubes fa-3x"></i>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="icl-promo-card is-deal h-100 d-flex align-items-center justify-content-between gap-3">
                <div class="min-w-0">
                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill mb-2 px-3 py-1 fw-semibold">
                        <i class="fa-solid fa-truck-fast me-1"></i>Multi-Kurir &amp; Transparan
                    </span>
                    <h3 class="h4 fw-bold text-dark mb-1">Cek Ongkir Sebelum Checkout</h3>
                    <p class="small text-secondary mb-3">Estimasi biaya kirim dihitung dari berat aktual atau volumetrik per toko resmi.</p>
                    <a href="{{ route('catalog', ['in_stock' => 1]) }}" class="btn btn-amber-cta btn-sm rounded-3 px-3 py-2">
                        Lihat Produk Tersedia <i class="fa-solid fa-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="d-none d-sm-flex align-items-center justify-content-center rounded-circle bg-white shadow-sm flex-shrink-0" style="width: 108px; height: 108px; color: #d97706;">
                    <i class="fa-solid fa-route fa-3x"></i>
                </div>
            </div>
        </div>
    </div>
</section>
