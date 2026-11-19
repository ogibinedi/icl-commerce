@extends('layouts.admin')

@section('title', 'Kelola Produk - '.$store['name'].' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Produk & Stok Toko')

@section('content')
    <div
        data-vue-component="store-product-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'categories' => $categories,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
