@extends('layouts.site')

@section('title', $page->title)
@section('description', $page->excerpt())

@section('content')
<div class="container page">
    <ol class="breadcrumb">
        <li><a href="{{ route('site.home') }}">خانه</a></li>
        <li aria-current="page">{{ \Illuminate\Support\Str::limit($page->title, 50) }}</li>
    </ol>

    <article class="post-article">
        <header class="post-header">
            <h1 class="post-title">{{ $page->title }}</h1>
        </header>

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
@endsection
