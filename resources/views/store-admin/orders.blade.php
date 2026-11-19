@extends('layouts.app')

@section('title', 'Pesanan & Pengiriman - '.$store['name'].' - '.config('app.name', 'ICL Commerce'))

@section('content')
    <x-store-admin-nav :store="$store" active="orders" />

    <div
        data-vue-component="store-order-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
