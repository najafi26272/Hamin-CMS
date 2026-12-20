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
                @if ($category?->description)
                    <p>{{ $category->description }}</p>
                @endif
            </div>
        </div>

        @if ($posts->isEmpty())
            <div class="empty">
                <x-site.icon name="file-text" />
                <div>نوشته‌ای ثبت نشده است.</div>
            </div>
        @else
            @php
                $display = $display ?? ($category?->displaySettings() ?? \App\Models\Category::DEFAULT_DISPLAY);
            @endphp
            <div @class([
                'grid',
                'cat-grid',
                'cat-d-'.$display['desktop_cols'],
                'cat-m-'.$display['mobile_cols'],
                'cat-layout-horizontal' => $display['layout'] === 'horizontal',
            ]) id="articles-list">
                @include('site.partials.post-items', [
                    'posts' => $posts,
                    'type' => 'article',
                    'showType' => false,
                    'display' => $display,
                ])
            </div>

            @include('site.partials.load-more', ['paginator' => $posts, 'target' => '#articles-list'])
        @endif
    </div>
@endsection
