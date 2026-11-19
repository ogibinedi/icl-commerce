@extends('layouts.admin')

@section('title', 'Dashboard Toko - '.$store['name'].' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Dashboard Toko')

@section('content')
    <div
        data-vue-component="store-dashboard-panel"
        data-vue-props="{{ json_encode([
            'store' => $store,
            'userSummary' => $userSummary,
            'apiBaseUrl' => url('/api/v1/stores/'.$store['slug'].'/admin'),
        ]) }}"
    ></div>
@endsection
