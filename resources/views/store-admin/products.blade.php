@extends('layouts.app')

@section('title', 'Kelola Produk - '.$store['name'].' - '.config('app.name', 'ICL Commerce'))

@section('content')
    <x-store-admin-nav :store="$store" active="products" />

    <div
        data-vue-component="store-product-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'categories' => $categories,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
