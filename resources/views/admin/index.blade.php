@extends('layouts.app')

@section('title', 'Panel Super Admin - '.config('app.name', 'ICL Commerce'))

@section('content')
    <div
        data-vue-component="super-admin-panel"
        data-vue-props="{{ json_encode([
            'categories' => $categories,
            'currentUserId' => $currentUserId,
            'apiBaseUrl' => url('/api/v1/admin'),
        ]) }}"
    ></div>
@endsection
