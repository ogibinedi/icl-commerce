<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', config('app.name', 'ICL Commerce'))</title>
        @stack('head')
        @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
    <body class="d-flex flex-column min-vh-100-dvh @yield('body_class')">
        <header class="bg-white border-bottom sticky-top">
            <div class="container py-2">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <a href="{{ route('home') }}" class="text-decoration-none text-dark fw-bold fs-5 d-inline-flex align-items-center gap-2">
                        <i class="fa-solid fa-store text-primary"></i>
                        <span>{{ config('app.name', 'ICL Commerce') }}</span>
                    </a>

                    <form action="{{ route('catalog') }}" method="GET" class="flex-grow-1 order-3 order-md-2" style="max-width: 480px;">
                        <div class="input-group input-group-sm">
                            <input
                                type="search"
                                name="q"
                                value="{{ request('q') }}"
                                class="form-control"
                                placeholder="Cari produk atau SKU..."
                                aria-label="Cari produk atau SKU"
                            >
                            <button type="submit" class="btn btn-primary" aria-label="Cari">
                                <i class="fa-solid fa-magnifying-glass"></i>
                            </button>
                        </div>
                    </form>

                    <nav class="d-flex align-items-center gap-2 order-2 order-md-3">
                        @auth
                            @php
                                $managedMembership = auth()->user()
                                    ->storeMemberships()
                                    ->where('is_active', true)
                                    ->with('store:id,slug,name')
                                    ->first();
                            @endphp
                            @if ($managedMembership?->store)
                                <a href="{{ route('store.admin.products.index', $managedMembership->store->slug) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fa-solid fa-sliders me-1"></i>
                                    <span class="d-none d-sm-inline">Kelola Toko</span>
                                </a>
                            @endif
                            <a href="{{ route('account') }}" class="btn btn-sm btn-outline-secondary">
                                <i class="fa-solid fa-user me-1"></i>
                                <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                            </a>
                            <form method="POST" action="{{ route('logout') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Keluar">
                                    <i class="fa-solid fa-right-from-bracket"></i>
                                </button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-sm btn-outline-secondary">
                                <i class="fa-solid fa-right-to-bracket me-1"></i>
                                Masuk
                            </a>
                            <a href="{{ route('register') }}" class="btn btn-sm btn-primary">
                                Daftar
                            </a>
                        @endauth
                    </nav>
                </div>
            </div>
        </header>

        <main class="container py-4 flex-grow-1">
            @yield('content')
        </main>

        <footer class="bg-white border-top py-3">
            <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-secondary">
                <span>{{ config('app.name', 'ICL Commerce') }}</span>
                <div class="d-flex align-items-center gap-3">
                    <a href="{{ route('sitemap') }}" class="text-secondary text-decoration-none">Sitemap</a>
                    <span>Igoy Creative Lab.</span>
                </div>
            </div>
        </footer>
    </body>
</html>
