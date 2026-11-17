<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>@yield('title', config('app.name', 'ICL Commerce'))</title>
        @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
    <body class="d-flex flex-column min-vh-100">
        <header class="bg-white border-bottom">
            <div class="container py-3 d-flex align-items-center justify-content-between gap-3">
                <a href="{{ route('home') }}" class="text-decoration-none text-dark fw-bold fs-5 d-inline-flex align-items-center gap-2">
                    <i class="fa-solid fa-store text-primary"></i>
                    <span>{{ config('app.name', 'ICL Commerce') }}</span>
                </a>

                <nav class="d-flex align-items-center gap-2">
                    @auth
                        <a href="{{ route('account') }}" class="btn btn-sm btn-outline-secondary">
                            <i class="fa-solid fa-user me-1"></i>
                            {{ auth()->user()->name }}
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="fa-solid fa-right-from-bracket me-1"></i>
                                Keluar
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
        </header>

        <main class="container py-4 flex-grow-1">
            @yield('content')
        </main>

        <footer class="bg-white border-top py-3">
            <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-secondary">
                <span>{{ config('app.name', 'ICL Commerce') }}</span>
                <span>Igoy Creative Lab.</span>
            </div>
        </footer>
    </body>
</html>
