@php
    $topBrands = \App\Support\StorefrontShowcase::topBrands();
    $testimonials = \App\Support\StorefrontShowcase::testimonials();
@endphp

<section class="icl-membership-banner p-4 p-lg-5 mt-5 mb-5" aria-label="Keanggotaan ICL Commerce">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-6">
            <span class="badge bg-success-subtle text-primary rounded-pill px-3 py-1 mb-2 fw-semibold">
                <i class="fa-solid fa-crown me-1"></i>ICL Member &amp; Mitra Toko
            </span>
            <h2 class="h3 fw-bold text-dark mb-2">Satu Akun, Banyak Keuntungan</h2>
            <p class="small text-secondary mb-3">
                Simpan alamat pengiriman, pantau riwayat transaksi, hingga kelola katalog produk toko Anda secara langsung dalam satu dasbor terintegrasi.
            </p>
            <div class="d-flex flex-wrap gap-2">
                @auth
                    <a href="{{ route('account') }}" class="btn btn-primary rounded-3 px-4 fw-semibold">
                        Buka Akun Saya
                    </a>
                @else
                    <a href="{{ route('register') }}" class="btn btn-primary rounded-3 px-4 fw-semibold">
                        Gabung Gratis Sekarang
                    </a>
                    <a href="{{ route('login') }}" class="btn btn-outline-primary rounded-3 px-3">
                        Masuk
                    </a>
                @endauth
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="row g-2">
                <div class="col-12 col-sm-6">
                    <div class="bg-white bg-opacity-90 border rounded-3 p-3 h-100">
                        <i class="fa-solid fa-truck-fast text-primary mb-2 d-block"></i>
                        <div class="fw-bold small text-dark">Pengiriman Prioritas</div>
                        <div class="text-secondary" style="font-size: 0.76rem;">Estimasi berat &amp; ongkir akurat</div>
                    </div>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="bg-white bg-opacity-90 border rounded-3 p-3 h-100">
                        <i class="fa-solid fa-location-dot text-primary mb-2 d-block"></i>
                        <div class="fw-bold small text-dark">Buku Alamat &amp; Resi</div>
                        <div class="text-secondary" style="font-size: 0.76rem;">Checkout lebih cepat &amp; lacak paket</div>
                    </div>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="bg-white bg-opacity-90 border rounded-3 p-3 h-100">
                        <i class="fa-solid fa-cubes text-primary mb-2 d-block"></i>
                        <div class="fw-bold small text-dark">Varian &amp; Rakitan</div>
                        <div class="text-secondary" style="font-size: 0.76rem;">Kombinasi multi-atribut fleksibel</div>
                    </div>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="bg-white bg-opacity-90 border rounded-3 p-3 h-100">
                        <i class="fa-solid fa-store text-primary mb-2 d-block"></i>
                        <div class="fw-bold small text-dark">Dukungan Multi-Toko</div>
                        <div class="text-secondary" style="font-size: 0.76rem;">Belanja langsung dari toko resmi</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mb-5" aria-label="Lini Produk dan Toko">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="icl-section-heading mb-0">Lini Produk &amp; Toko</h2>
        <span class="small text-secondary">Akses Cepat Kategori</span>
    </div>
    <div class="row row-cols-2 row-cols-sm-3 row-cols-lg-6 g-2 g-md-3">
        @foreach ($topBrands as $brand)
            <div class="col">
                <a href="{{ $brand['href'] }}" class="icl-brand-pill text-decoration-none">
                    <i class="{{ $brand['icon'] }}"></i>
                    <span class="small">{{ $brand['name'] }}</span>
                </a>
            </div>
        @endforeach
    </div>
</section>

@if (! empty($testimonials))
    <section class="mb-2" aria-label="Ulasan Pelanggan">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h2 class="icl-section-heading mb-0">Ulasan Pelanggan</h2>
        </div>
        <div class="row g-3">
            @foreach ($testimonials as $item)
                <div class="col-12 col-md-4">
                    <div class="icl-testimonial-card d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <div class="rounded-circle bg-success-subtle text-primary fw-bold d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 40px; height: 40px; font-size: 0.82rem;">
                                    {{ $item['initials'] }}
                                </div>
                                <div class="min-w-0">
                                    <div class="fw-bold small text-dark text-break">{{ $item['name'] }}</div>
                                    <div class="text-success d-flex align-items-center gap-1" style="font-size: 0.72rem;">
                                        <i class="fa-solid fa-circle-check flex-shrink-0"></i>
                                        <span class="text-break">{{ $item['role'] }}</span>
                                    </div>
                                </div>
                            </div>
                            <i class="fa-solid fa-quote-right text-secondary opacity-25 fs-4 flex-shrink-0"></i>
                        </div>

                        <div class="icl-rating-stars mb-2" aria-label="Rating {{ $item['rating'] }} dari 5">
                            @for ($i = 0; $i < $item['rating']; $i++)
                                <i class="fa-solid fa-star"></i>
                            @endfor
                        </div>

                        <p class="small text-secondary mb-0 flex-grow-1">{{ $item['quote'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
