@php
    $heroSlides = \App\Support\StorefrontShowcase::heroSlides();
@endphp

<section class="icl-hero-wrap mb-4" aria-label="Sorotan Promo Utama">
    <div id="heroStorefrontCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="6500">
        <div class="carousel-indicators icl-hero-indicators">
            @foreach ($heroSlides as $idx => $slide)
                <button
                    type="button"
                    data-bs-target="#heroStorefrontCarousel"
                    data-bs-slide-to="{{ $idx }}"
                    class="{{ $idx === 0 ? 'active' : '' }}"
                    aria-current="{{ $idx === 0 ? 'true' : 'false' }}"
                    aria-label="Slide {{ $idx + 1 }}"
                ></button>
            @endforeach
        </div>

        <div class="carousel-inner">
            @foreach ($heroSlides as $idx => $slide)
                <div class="carousel-item {{ $idx === 0 ? 'active' : '' }}">
                    <div class="icl-hero-slide theme-{{ $slide['theme'] }}">
                        <div class="icl-hero-discount-seal d-none d-lg-flex">
                            <span style="font-size: 0.62rem; letter-spacing: 0.04em;">{{ $slide['badge_top'] }}</span>
                            <span class="fw-bold fs-4 my-0">{{ $slide['badge_value'] }}</span>
                            <span style="font-size: 0.62rem; letter-spacing: 0.04em;">{{ $slide['badge_bottom'] }}</span>
                        </div>

                        <div class="row align-items-center g-4 w-100 mx-0">
                            <div class="col-12 col-lg-6">
                                <span class="icl-hero-eyebrow mb-3">
                                    <i class="fa-solid fa-sparkles"></i>
                                    {{ $slide['eyebrow'] }}
                                </span>

                                <h1 class="icl-hero-title mb-3">
                                    {{ $slide['title_prefix'] }}
                                    <span class="d-block highlight">{{ $slide['title_highlight'] }}</span>
                                </h1>

                                <p class="text-secondary mb-4" style="max-width: 500px;">
                                    {{ $slide['subtitle'] }}
                                </p>

                                <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                                    <a href="{{ $slide['primary_cta_href'] }}" class="btn btn-primary rounded-3 px-4 py-2 fw-semibold">
                                        {{ $slide['primary_cta_label'] }}
                                        <i class="fa-solid fa-arrow-right ms-2"></i>
                                    </a>
                                    <a href="{{ $slide['secondary_cta_href'] }}" class="btn btn-light border rounded-3 px-4 py-2 fw-semibold bg-white">
                                        {{ $slide['secondary_cta_label'] }}
                                    </a>
                                    <span class="badge bg-white text-primary border px-3 py-2 rounded-pill fw-semibold">
                                        Kode: <span class="text-dark">{{ $slide['promo_code'] }}</span>
                                    </span>
                                </div>

                                <div class="d-flex flex-wrap align-items-center gap-3 gap-md-4 small text-dark fw-medium">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <i class="fa-solid fa-tag text-primary"></i>
                                        Harga Transparan
                                    </span>
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <i class="fa-solid fa-circle-check text-primary"></i>
                                        100% Original
                                    </span>
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <i class="fa-solid fa-rotate-left text-primary"></i>
                                        Garansi Terjaga
                                    </span>
                                </div>
                            </div>

                            <div class="col-12 col-lg-6 d-none d-lg-block">
                                <div class="icl-hero-stage">
                                    <div class="icl-pedestal-card" style="width: 170px;">
                                        <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-2" style="width: 68px; height: 68px; color: #165b33;">
                                            <i class="fa-solid fa-headphones fa-2x"></i>
                                        </div>
                                        <div class="small fw-bold text-dark">Audio &amp; Gadget</div>
                                        <div class="text-primary fw-semibold" style="font-size: 0.78rem;">Mulai Rp 249rb</div>
                                    </div>

                                    <div class="icl-pedestal-card" style="width: 195px; transform: translateY(-16px);">
                                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 82px; height: 82px; background-color: #e6f2ea; color: #165b33;">
                                            <i class="fa-solid fa-laptop fa-2x"></i>
                                        </div>
                                        <div class="fw-bold text-dark small">Ultrabook &amp; PC Custom</div>
                                        <div class="text-secondary" style="font-size: 0.74rem;">Varian RAM &amp; SSD</div>
                                        <span class="badge bg-primary rounded-pill mt-2">Stok Ready</span>
                                    </div>

                                    <div class="icl-pedestal-card" style="width: 165px;">
                                        <div class="rounded-circle bg-warning-subtle d-inline-flex align-items-center justify-content-center mb-2" style="width: 64px; height: 64px; color: #b45309;">
                                            <i class="fa-solid fa-shirt fa-2x"></i>
                                        </div>
                                        <div class="small fw-bold text-dark">Fashion Harian</div>
                                        <div class="text-primary fw-semibold" style="font-size: 0.78rem;">Cotton 30s</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <button class="carousel-control-prev icl-carousel-arrow prev" type="button" data-bs-target="#heroStorefrontCarousel" data-bs-slide="prev" aria-label="Slide sebelumnya">
            <i class="fa-solid fa-chevron-left"></i>
        </button>
        <button class="carousel-control-next icl-carousel-arrow next" type="button" data-bs-target="#heroStorefrontCarousel" data-bs-slide="next" aria-label="Slide berikutnya">
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</section>
