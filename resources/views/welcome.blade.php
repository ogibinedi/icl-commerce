<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'ICL Commerce') }}</title>
        @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    </head>
    <body>
        <header class="bg-white border-bottom">
            <div class="container py-3 d-flex align-items-center justify-content-between gap-3">
                <a href="/" class="text-decoration-none text-dark fw-bold fs-5 d-inline-flex align-items-center gap-2">
                    <i class="fa-solid fa-store text-primary"></i>
                    <span>{{ config('app.name', 'ICL Commerce') }}</span>
                </a>
                <span class="badge text-bg-light border text-secondary">Fondasi Fase 1A</span>
            </div>
        </header>

        <main class="container py-5">
            <div class="bg-white border rounded p-4">
                <h1 class="h4 fw-semibold mb-2">Platform E-Commerce Modular Monolith</h1>
                <p class="text-secondary mb-4">
                    Kerangka Laravel 13, MariaDB, Redis, Sanctum API v1, Bootstrap 5.3, Font Awesome 7.3.1, dan Vue 3 siap dikembangkan.
                </p>
                <div
                    data-vue-component="store-status-chip"
                    data-vue-props='@json(["apiHealthUrl" => url("/api/v1/health")])'
                ></div>
            </div>
        </main>
    </body>
</html>
