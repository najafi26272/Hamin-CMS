@extends('layouts.site')

@section('title', $page->title)
@section('description', $page->excerpt())

@php
    $showTitle = $page->showsTitle();
    $showBreadcrumb = $page->showsBreadcrumb();
@endphp

@if (! empty($isPreview))
    @push('head')
        <meta name="robots" content="noindex, nofollow">
    @endpush
@endif

@if ($page->usesBuilder())
    @push('head')
        <link rel="stylesheet"
              href="{{ asset('assets/front/css/page-builder.css') }}?v={{ filemtime(public_path('assets/front/css/page-builder.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/front/js/page-builder.js') }}?v={{ filemtime(public_path('assets/front/js/page-builder.js')) }}" defer></script>
    @endpush
@endif

@section('content')
@if (! empty($isPreview))
    <div class="maintenance-bar">
        @if (! $page->is_active)
            حالت پیش‌نمایش: این برگه هنوز منتشر نشده و فقط برای مدیران قابل مشاهده است.
        @else
            حالت پیش‌نمایش برگه.
        @endif
        <a href="{{ route('pages.edit', ['page' => $page]) }}" class="ms-2">ویرایش برگه</a>
    </div>
@endif

@if ($page->usesBuilder())
    @if ($showTitle || $showBreadcrumb)
        <div class="container page pb-default-head">
            @if ($showBreadcrumb)
                <ol class="breadcrumb">
                    <li><a href="{{ route('site.home') }}">خانه</a></li>
                    <li aria-current="page">{{ \Illuminate\Support\Str::limit($page->title, 50) }}</li>
                </ol>
            @endif

            @if ($showTitle)
                <header class="post-header">
                    <h1 class="post-title">{{ $page->title }}</h1>
                </header>
            @endif
        </div>
    @endif

    @include('page-builder.render', [
        'page' => $page,
        'sections' => $builderSections ?? [],
    ])
@else
    <div class="container page">
        @if ($showBreadcrumb)
            <ol class="breadcrumb">
                <li><a href="{{ route('site.home') }}">خانه</a></li>
                <li aria-current="page">{{ \Illuminate\Support\Str::limit($page->title, 50) }}</li>
            </ol>
        @endif

        <article class="post-article">
            @if ($showTitle)
                <header class="post-header">
                    <h1 class="post-title">{{ $page->title }}</h1>
                </header>
            @endif

            @if ($page->image_url)
                <figure class="post-media is-image">
                    <img src="{{ $page->image_url }}" alt="{{ $page->title }}">
                </figure>
            @endif

            @if (trim(strip_tags((string) $page->content)) !== '')
                <div class="post-content">
                    {!! \App\Support\HtmlSanitizer::clean($page->content) !!}
                </div>
            @endif
        </article>
    </div>
@endif
@endsection
