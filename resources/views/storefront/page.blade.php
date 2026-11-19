@extends('layouts.app')

@section('title', $page->title.' - '.($siteSettings['site_name'] ?? config('app.name', 'ICL Commerce')))

@push('head')
    @if ($page->excerpt)
        <meta name="description" content="{{ $page->excerpt }}">
    @endif
    <link rel="canonical" href="{{ route('pages.show', $page->slug) }}">
@endpush

@section('content')
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="breadcrumb small mb-0">
            <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none">Beranda</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $page->title }}</li>
        </ol>
    </nav>

    <article class="icl-surface-card p-4 p-md-5">
        <header class="border-bottom pb-3 mb-4">
            <h1 class="h3 fw-bold text-dark mb-2">{{ $page->title }}</h1>
            @if ($page->excerpt)
                <p class="text-secondary mb-0" style="max-width: 68ch;">{{ $page->excerpt }}</p>
            @endif
        </header>

        <div class="icl-cms-prose">
            @foreach ($blocks as $block)
                @if ($block['type'] === 'h2')
                    <h2>{{ $block['text'] }}</h2>
                @elseif ($block['type'] === 'h3')
                    <h3>{{ $block['text'] }}</h3>
                @elseif ($block['type'] === 'ul')
                    <ul>
                        @foreach ($block['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @else
                    <p>{{ $block['text'] }}</p>
                @endif
            @endforeach
        </div>
    </article>
@endsection
