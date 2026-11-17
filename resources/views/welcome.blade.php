@extends('layouts.app')

@section('title', config('app.name', 'ICL Commerce'))

@section('content')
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
@endsection
