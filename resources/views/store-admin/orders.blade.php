@extends('layouts.admin')

@section('title', 'Pesanan & Pengiriman - '.$store['name'].' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Pesanan & Pengiriman')

@section('content')
    <div
        data-vue-component="store-order-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
