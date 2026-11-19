@extends('layouts.app')

@section('title', 'Keranjang Belanja - '.config('app.name', 'ICL Commerce'))

@section('content')
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="breadcrumb small mb-0">
            <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none">Beranda</a></li>
            <li class="breadcrumb-item active" aria-current="page">Keranjang Belanja</li>
        </ol>
    </nav>

    <div
        data-vue-component="checkout-workbench"
        data-vue-props="{{ json_encode($workbenchProps) }}"
    ></div>
@endsection
