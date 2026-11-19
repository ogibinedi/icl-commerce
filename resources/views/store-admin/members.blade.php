@extends('layouts.app')

@section('title', 'Anggota Toko - '.$store['name'].' - '.config('app.name', 'ICL Commerce'))

@section('content')
    <x-store-admin-nav :store="$store" active="members" />

    <div
        data-vue-component="store-member-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'currentUserId' => $currentUserId,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
