@extends('layouts.site')

@section('title', $title)

@section('content')
    <div class="container page">
        <div class="page-head">
            <div>
                <div class="page-title-row">
                    <h1>{{ $title }}</h1>
                    <span class="page-count">{{ number_format($posts->total()) }} مورد</span>
                </div>
            </div>
        </div>

{{--        @php($keep = array_filter(['q' => $q ?: null, 'tag' => $tag?->slug]))--}}
{{--        <nav class="tabs" aria-label="قالب آثار هنری">--}}
{{--            <a href="{{ route('site.posts', $keep) }}" @class(['tab', 'active' => ! $type])>همه</a>--}}
{{--            @foreach (\App\Models\Post::artworkTypes() as $key => $cfg)--}}
{{--                <a href="{{ route('site.posts', $keep + ['type' => $key]) }}" @class(['tab', 'active' => $type === $key])>{{ $cfg['label'] }}</a>--}}
{{--            @endforeach--}}
{{--        </nav>--}}

        @if ($artists->isNotEmpty())
            <h2 style="font-size: 17px">هنرمندان</h2>
            <div class="grid grid-4" style="margin-bottom: 30px">
                @foreach ($artists as $artist)
                    @include('site.partials.artist-card')
                @endforeach
            </div>
        @endif

        @if ($posts->isEmpty())
            <div class="empty">
                <x-site.icon name="search" />
                <div>موردی پیدا نشد.</div>
            </div>
        @else
            @if ($type === 'audio')
                <div class="grid grid-2" id="posts-list">
                    @include('site.partials.post-items', ['posts' => $posts, 'type' => $type, 'showType' => false])
                </div>
            @else
                <div @class(['grid', 'grid-3' => $type === 'video', 'grid-4' => $type !== 'video', 'grid-visual' => $type === 'visual']) id="posts-list">
                    @include('site.partials.post-items', ['posts' => $posts, 'type' => $type, 'showType' => ! $type])
                </div>
            @endif

            @include('site.partials.load-more', ['paginator' => $posts, 'target' => '#posts-list'])
        @endif
    </div>
@endsection
