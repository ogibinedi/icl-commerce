@extends('layouts.app')

@section('title', 'Cek Pesanan Tamu - '.config('app.name', 'ICL Commerce'))

@section('content')
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="breadcrumb small mb-0">
            <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none">Beranda</a></li>
            <li class="breadcrumb-item active" aria-current="page">Cek Pesanan Tamu</li>
        </ol>
    </nav>

    <div
        data-vue-component="guest-order-lookup"
        data-vue-props="{{ json_encode($lookupProps) }}"
    ></div>
@endsection
