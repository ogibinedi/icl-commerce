@extends('layouts.admin')

@section('title', 'Panel Super Admin - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))
@section('page_heading', 'Panel Super Admin')

@section('content')
    <div
        data-vue-component="super-admin-panel"
        data-vue-props="{{ json_encode([
            'categories' => $categories,
            'currentUserId' => $currentUserId,
            'initialTab' => $initialTab ?? 'overview',
            'userSummary' => $userSummary ?? ['name' => 'Super Admin', 'email' => ''],
            'apiBaseUrl' => url('/api/v1/admin'),
        ]) }}"
    ></div>
@endsection
