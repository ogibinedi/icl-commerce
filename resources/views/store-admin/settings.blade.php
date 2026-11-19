@extends('layouts.admin')

@section('title', 'Pengaturan Toko - '.$store['name'].' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Pengaturan Profil & Etalase Toko')

@section('content')
    <div
        data-vue-component="store-settings-manager"
        data-vue-props="{{ json_encode([
            'initialStore' => $store,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
