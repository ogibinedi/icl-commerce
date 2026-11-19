<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', ($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))</title>
        @stack('head')
        @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
    <body class="d-flex flex-column min-vh-100-dvh @yield('body_class')">
        @php
            $brandName = $siteSettings['site_name'] ?? config('app.name', 'ICL Commerce');
            $brandTagline = $siteSettings['site_tagline'] ?? 'Belanja Mudah & Terkurasi';
            $announcementEnabled = ($siteSettings['announcement_enabled'] ?? '1') === '1';
            $newsletterEnabled = ($siteSettings['newsletter_enabled'] ?? '1') === '1';
        @endphp

        @if ($announcementEnabled)
            <div class="icl-announcement-bar py-2">
                <div class="icl-shell d-flex flex-wrap align-items-center justify-content-center justify-content-md-between gap-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-md-start gap-2 text-center text-md-start">
                        @if (! empty($siteSettings['announcement_badge']))
                            <span class="badge rounded-pill bg-white text-primary fw-bold px-2 py-1" style="font-size: 0.7rem;">
                                <i class="fa-solid fa-leaf me-1" aria-hidden="true"></i>{{ $siteSettings['announcement_badge'] }}
                            </span>
                        @endif
                        <span>{{ $siteSettings['announcement_text'] ?? 'Stok atomik real-time & ongkir multi-kurir terintegrasi' }}</span>
                    </div>
                    @if (! empty($siteSettings['announcement_cta_label']) && ! empty($siteSettings['announcement_cta_url']))
                        <a href="{{ $siteSettings['announcement_cta_url'] }}" class="icl-announcement-cta">
                            {{ $siteSettings['announcement_cta_label'] }}
                        </a>
                    @endif
                </div>
            </div>
        @endif

        <header class="icl-header sticky-top">
            <div class="icl-shell py-2 py-lg-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 gap-lg-3">
                    <a href="{{ route('home') }}" class="text-decoration-none text-dark fw-bold fs-5 d-inline-flex align-items-center gap-2 min-w-0">
                        <span class="icl-brand-mark" aria-hidden="true">
                            <i class="fa-solid fa-bag-shopping"></i>
                        </span>
                        <span class="d-flex flex-column lh-1 min-w-0">
                            <span class="text-truncate">{{ $brandName }}</span>
                            <small class="text-secondary fw-normal d-none d-sm-inline" style="font-size: 0.68rem;">{{ $brandTagline }}</small>
                        </span>
                    </a>

                    <form action="{{ route('catalog') }}" method="GET" class="flex-grow-1 order-3 order-lg-2 mx-lg-3 w-100 w-lg-auto" style="max-width: 720px;">
                        <div class="input-group icl-search-group">
                            <select
                                name="category"
                                class="form-select form-select-sm icl-search-cat d-none d-sm-block"
                                aria-label="Filter kategori pencarian"
                            >
                                <option value="">Semua Kategori</option>
                                @foreach ($navCategories ?? collect() as $navCat)
                                    <option value="{{ $navCat->slug }}" @selected(request('category') === $navCat->slug)>
                                        {{ $navCat->name }}
                                    </option>
                                @endforeach
                            </select>
                            <input
                                type="search"
                                name="q"
                                value="{{ request('q') }}"
                                class="form-control"
                                placeholder="Cari produk, laptop, komponen PC, atau SKU..."
                                aria-label="Cari produk atau SKU"
                            >
                            <button type="submit" class="btn btn-primary icl-search-submit" aria-label="Cari">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            </button>
                        </div>
                    </form>

                    <nav class="d-flex flex-wrap align-items-center justify-content-end gap-2 order-2 order-lg-3" aria-label="Navigasi Akun dan Keranjang">
                        <a
                            href="{{ route('wishlist.index') }}"
                            class="icl-nav-icon-btn"
                            aria-label="Buka Wishlist Saya"
                        >
                            <i class="fa-regular fa-heart text-primary" aria-hidden="true"></i>
                            <span class="d-none d-xl-inline">Favorit</span>
                            <span class="icl-cart-badge tabular-nums" data-wishlist-count>0</span>
                        </a>

                        <button
                            type="button"
                            class="icl-nav-icon-btn"
                            data-bs-toggle="offcanvas"
                            data-bs-target="#cartOffcanvas"
                            aria-controls="cartOffcanvas"
                            aria-label="Buka Keranjang Belanja"
                        >
                            <i class="fa-solid fa-cart-shopping text-primary" aria-hidden="true"></i>
                            <span class="d-none d-xl-inline">Keranjang</span>
                            <span class="icl-cart-badge tabular-nums" data-cart-count>0</span>
                        </button>

                        @auth
                            @php
                                $managedMembership = auth()->user()
                                    ->storeMemberships()
                                    ->where('is_active', true)
                                    ->with('store:id,slug,name')
                                    ->first();
                            @endphp
                            @if (auth()->user()->is_super_admin)
                                <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline-dark rounded-3">
                                    <i class="fa-solid fa-shield-halved me-1" aria-hidden="true"></i>
                                    <span class="d-none d-sm-inline">Panel Pusat</span>
                                </a>
                            @endif
                            @if ($managedMembership?->store)
                                <a href="{{ route('store.admin.dashboard', $managedMembership->store->slug) }}" class="btn btn-sm btn-outline-primary rounded-3">
                                    <i class="fa-solid fa-sliders me-1" aria-hidden="true"></i>
                                    <span class="d-none d-sm-inline">Kelola Toko</span>
                                </a>
                            @endif
                            <a href="{{ route('account') }}" class="icl-nav-icon-btn">
                                <i class="fa-regular fa-user text-primary"></i>
                                <span class="d-none d-sm-inline text-truncate" style="max-width: 110px;">{{ auth()->user()->name }}</span>
                            </a>
                            <form method="POST" action="{{ route('logout') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" aria-label="Keluar" title="Keluar">
                                    <i class="fa-solid fa-right-from-bracket"></i>
                                </button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="icl-nav-icon-btn">
                                <i class="fa-regular fa-user text-primary"></i>
                                <span class="d-none d-sm-inline">Masuk</span>
                            </a>
                            <a href="{{ route('register') }}" class="btn btn-sm btn-primary rounded-3 px-3 fw-semibold">
                                Daftar
                            </a>
                        @endauth
                    </nav>
                </div>
            </div>

            <div class="icl-subnav">
                <div class="icl-shell py-1 d-flex align-items-center justify-content-between gap-3">
                    <div class="icl-subnav-scroll">
                        <a
                            href="{{ route('home') }}"
                            class="icl-subnav-link {{ request()->routeIs('home') && ! request('category') ? 'is-active' : '' }}"
                        >
                            <i class="fa-solid fa-house-chimney"></i>
                            <span>Beranda</span>
                        </a>
                        <a
                            href="{{ route('catalog') }}"
                            class="icl-subnav-link {{ request()->routeIs('catalog') && ! request('category') ? 'is-active' : '' }}"
                        >
                            <i class="fa-solid fa-border-all"></i>
                            <span>Semua Produk</span>
                        </a>
                        @foreach ($navCategories ?? collect() as $navCat)
                            <a
                                href="{{ route('catalog', ['category' => $navCat->slug]) }}"
                                class="icl-subnav-link {{ request('category') === $navCat->slug ? 'is-active' : '' }}"
                            >
                                <span>{{ $navCat->name }}</span>
                            </a>
                            @foreach ($navCat->children as $childNavCat)
                                <a
                                    href="{{ route('catalog', ['category' => $childNavCat->slug]) }}"
                                    class="icl-subnav-link {{ request('category') === $childNavCat->slug ? 'is-active' : '' }}"
                                >
                                    <span>{{ $childNavCat->name }}</span>
                                </a>
                            @endforeach
                        @endforeach
                        <a
                            href="{{ route('orders.guest_lookup') }}"
                            class="icl-subnav-link {{ request()->routeIs('orders.guest_lookup') ? 'is-active' : '' }}"
                        >
                            <i class="fa-solid fa-magnifying-glass-location"></i>
                            <span>Cek Pesanan</span>
                        </a>
                        @foreach ($storefrontHeaderMenus ?? [] as $headerMenu)
                            @php
                                $menuActive = request()->getRequestUri() === $headerMenu['url'];
                            @endphp
                            <a
                                href="{{ $headerMenu['url'] }}"
                                class="icl-subnav-link {{ $menuActive ? 'is-active' : '' }}"
                                @if (! empty($headerMenu['open_in_new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                            >
                                @if (! empty($headerMenu['icon']))
                                    <i class="{{ $headerMenu['icon'] }}" aria-hidden="true"></i>
                                @endif
                                <span>{{ $headerMenu['label'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <div class="d-none d-lg-flex align-items-center gap-2 small text-secondary text-nowrap">
                        <i class="fa-solid fa-circle-check text-primary"></i>
                        <span>Stok Terverifikasi &bull; Pengiriman Cepat</span>
                    </div>
                </div>
            </div>
        </header>

        <main class="icl-shell py-4 flex-grow-1">
            @yield('content')
        </main>

        <footer class="mt-4">
            @if ($newsletterEnabled)
                <section class="icl-newsletter-band py-4">
                    <div class="icl-shell">
                        <div class="row align-items-center g-3">
                            <div class="col-12 col-lg-6">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rounded-circle bg-white text-primary d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                                        <i class="fa-regular fa-envelope fs-5"></i>
                                    </div>
                                    <div>
                                        <h2 class="h6 fw-bold mb-1">{{ $siteSettings['newsletter_title'] ?? 'Berlangganan Newsletter Kami' }}</h2>
                                        <p class="small mb-0 opacity-75">{{ $siteSettings['newsletter_subtitle'] ?? 'Dapatkan info rilis produk baru dan pembaruan katalog toko langsung di daftar catatan Anda.' }}</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-lg-6">
                                <form class="icl-newsletter-form d-flex flex-wrap flex-sm-nowrap align-items-center gap-2" data-newsletter-form>
                                    <input
                                        type="email"
                                        class="form-control min-w-0 flex-grow-1"
                                        placeholder="Masukkan alamat email Anda..."
                                        aria-label="Alamat email newsletter"
                                        required
                                    >
                                    <button type="submit" class="btn btn-dark btn-sm py-2 text-nowrap flex-shrink-0 ms-auto">
                                        Berlangganan
                                    </button>
                                </form>
                                <div class="small mt-2 text-white-50 d-none" data-newsletter-feedback></div>
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <div class="icl-footer-base py-4">
                <div class="icl-shell">
                    <div class="row g-4 pb-3 border-bottom">
                        <div class="col-12 col-md-4">
                            <a href="{{ route('home') }}" class="text-decoration-none text-dark fw-bold fs-5 d-inline-flex align-items-center gap-2 mb-2">
                                <span class="icl-brand-mark" style="width: 32px; height: 32px; font-size: 0.85rem;">
                                    <i class="fa-solid fa-bag-shopping"></i>
                                </span>
                                <span>{{ $brandName }}</span>
                            </a>
                            <p class="small text-secondary mb-2">
                                {{ $siteSettings['footer_description'] ?? 'Platform e-commerce terpadu untuk produk fashion, elektronik, hingga komponen PC custom.' }}
                            </p>
                            @if (! empty($siteSettings['support_email']) || ! empty($siteSettings['support_phone']))
                                <div class="small text-secondary d-flex flex-column gap-1">
                                    @if (! empty($siteSettings['support_email']))
                                        <span><i class="fa-regular fa-envelope text-primary me-1" aria-hidden="true"></i>{{ $siteSettings['support_email'] }}</span>
                                    @endif
                                    @if (! empty($siteSettings['support_phone']))
                                        <span><i class="fa-solid fa-phone text-primary me-1" aria-hidden="true"></i>{{ $siteSettings['support_phone'] }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="fw-semibold small mb-2 text-dark">Kategori Populer</div>
                            <ul class="list-unstyled small mb-0 d-flex flex-column gap-1">
                                <li><a href="{{ route('catalog') }}" class="text-secondary text-decoration-none">Semua Produk</a></li>
                                @foreach (($navCategories ?? collect())->take(4) as $footCat)
                                    <li>
                                        <a href="{{ route('catalog', ['category' => $footCat->slug]) }}" class="text-secondary text-decoration-none">
                                            {{ $footCat->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="col-6 col-md-2">
                            <div class="fw-semibold small mb-2 text-dark">Akun &amp; Toko</div>
                            <ul class="list-unstyled small mb-0 d-flex flex-column gap-1">
                                @auth
                                    <li><a href="{{ route('account') }}" class="text-secondary text-decoration-none">Akun Saya</a></li>
                                @else
                                    <li><a href="{{ route('login') }}" class="text-secondary text-decoration-none">Masuk</a></li>
                                    <li><a href="{{ route('register') }}" class="text-secondary text-decoration-none">Daftar Akun</a></li>
                                @endauth
                                <li><a href="{{ route('wishlist.index') }}" class="text-secondary text-decoration-none">Wishlist</a></li>
                                <li><a href="{{ route('orders.guest_lookup') }}" class="text-secondary text-decoration-none">Cek Pesanan Tamu</a></li>
                                <li><a href="{{ route('sitemap') }}" class="text-secondary text-decoration-none">Sitemap</a></li>
                            </ul>
                        </div>

                        <div class="col-12 col-md-3">
                            @if (! empty($storefrontFooterMenus))
                                <div class="fw-semibold small mb-2 text-dark">Informasi &amp; Panduan</div>
                                <ul class="list-unstyled small mb-0 d-flex flex-column gap-1">
                                    @foreach ($storefrontFooterMenus as $footMenu)
                                        <li>
                                            <a
                                                href="{{ $footMenu['url'] }}"
                                                class="text-secondary text-decoration-none"
                                                @if (! empty($footMenu['open_in_new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                                            >
                                                {{ $footMenu['label'] }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <div class="fw-semibold small mb-2 text-dark">Jaminan Layanan</div>
                                <div class="d-flex flex-wrap gap-2 small text-secondary">
                                    <span class="badge text-bg-light border text-secondary fw-normal py-2 px-2">
                                        <i class="fa-solid fa-shield-halved text-primary me-1"></i> Aman
                                    </span>
                                    <span class="badge text-bg-light border text-secondary fw-normal py-2 px-2">
                                        <i class="fa-solid fa-truck-fast text-primary me-1"></i> Cepat
                                    </span>
                                    <span class="badge text-bg-light border text-secondary fw-normal py-2 px-2">
                                        <i class="fa-solid fa-rotate-left text-primary me-1"></i> Mudah
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2 small text-secondary">
                        <span>&copy; {{ date('Y') }} {{ $brandName }}. Seluruh hak cipta dilindungi.</span>
                        <div class="d-flex align-items-center gap-3">
                            <a href="{{ route('sitemap') }}" class="text-secondary text-decoration-none">Sitemap</a>
                            <span>{{ $siteSettings['footer_copyright'] ?? 'Igoy Creative Lab.' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </footer>

        <div class="offcanvas offcanvas-end" tabindex="-1" id="cartOffcanvas" aria-labelledby="cartOffcanvasLabel">
            <div class="offcanvas-header border-bottom">
                <h5 class="offcanvas-title fw-bold d-flex align-items-center gap-2" id="cartOffcanvasLabel">
                    <i class="fa-solid fa-cart-shopping text-primary" aria-hidden="true"></i>
                    <span>Keranjang Belanja</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup keranjang"></button>
            </div>
            <div class="offcanvas-body d-flex flex-column">
                <div id="iclCartLoading" class="text-center py-5 my-auto d-none" role="status">
                    <div class="spinner-border spinner-border-sm text-primary mb-2" aria-hidden="true"></div>
                    <p class="small text-secondary mb-0">Memuat keranjang belanja...</p>
                </div>

                <div id="iclCartError" class="alert alert-danger small d-none mb-3" role="alert">
                    <div id="iclCartErrorMessage" class="mb-2">Gagal memuat keranjang belanja.</div>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-3" data-cart-retry>
                        Coba Lagi
                    </button>
                </div>

                <div id="iclCartEmpty" class="text-center py-5 my-auto">
                    <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 64px; height: 64px;" aria-hidden="true">
                        <i class="fa-solid fa-bag-shopping fa-lg text-primary"></i>
                    </div>
                    <h6 class="fw-bold mb-1">Keranjang Anda masih kosong</h6>
                    <p class="small text-secondary mb-3">
                        Pilih produk dari katalog dan tentukan varian atau komponen tambahan untuk mulai berbelanja.
                    </p>
                    <a href="{{ route('catalog') }}" class="btn btn-primary btn-sm rounded-3 px-3 py-2 fw-semibold" data-bs-dismiss="offcanvas">
                        Jelajahi Katalog
                    </a>
                </div>

                <div id="iclCartList" class="d-flex flex-column gap-2 flex-grow-1 overflow-auto"></div>

                <div id="iclCartSummary" class="border-top pt-3 mt-3 d-none">
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
                        <span class="small text-secondary">Subtotal Belanja</span>
                        <strong id="iclCartSubtotal" class="fs-5 text-primary tabular-nums ms-auto">Rp 0</strong>
                    </div>
                    <div class="d-grid gap-2">
                        <a href="{{ route('checkout.index') }}" class="btn btn-primary rounded-3 py-2 fw-semibold">
                            Lanjut ke Checkout
                        </a>
                        <a href="{{ route('cart.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 py-2">
                            Kelola Keranjang Lengkap
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
            <div id="iclPreviewToast" class="toast align-items-center text-bg-dark border-0 rounded-3" role="status" aria-live="polite" aria-atomic="true">
                <div class="d-flex">
                    <div id="iclPreviewToastBody" class="toast-body small"></div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
                </div>
            </div>
        </div>
    </body>
</html>
