@extends('layouts.admin')

@section('title', 'Pengaturan Halaman & Menu - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Pengaturan Halaman & Menu Dinamis')

@section('content')
    <div
        data-vue-component="super-admin-cms-manager"
        data-vue-props="{{ json_encode([
            'initialData' => $initialData,
            'apiBaseUrl' => url('/api/v1/admin/cms'),
        ]) }}"
    ></div>
@endsection
