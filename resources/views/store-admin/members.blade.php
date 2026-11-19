@extends('layouts.admin')

@section('title', 'Anggota Toko - '.$store['name'].' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Anggota Toko')

@section('content')
    <div
        data-vue-component="store-member-manager"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'currentUserId' => $currentUserId,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
