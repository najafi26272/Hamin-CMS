@extends('layouts.site')

@section('title', $artist->first_name.' '.$artist->last_name)

@section('content')
<div class="container page">
    <ol class="breadcrumb">
        <li><a href="{{ route('site.home') }}">خانه</a></li>
        <li><a href="{{ route('site.artists') }}">هنرمندان</a></li>
        <li aria-current="page">{{ $artist->first_name }} {{ $artist->last_name }}</li>
    </ol>

    <div class="profile-head">
        <img src="{{ $artist->avatar_url }}" alt="">

        <div class="profile-info">
            <h1>{{ $artist->first_name }} {{ $artist->last_name }}</h1>
            <div class="profile-tags">
                @foreach ($artist->artSpecialties as $specialty)
                    <span class="chip is-teal">{{ $specialty->name }}</span>
                @endforeach
                @if ($artist->residenceCity)
                    <span class="chip"><x-site.icon name="map-pin" /> {{ $artist->state?->name }}/{{ $artist->residenceCity?->name }}</span>
                @endif
                @if ($artist->instagram_id)
                    <a href="https://instagram.com/{{ $artist->instagram_id }}" target="_blank" rel="noopener" class="chip" dir="ltr"><x-site.icon name="instagram" /> {{ $artist->instagram_id }}</a>
                @endif
            </div>
        </div>

        @if (filled($artist->description))
            <div class="profile-bio" data-bio>
                <h2 class="profile-bio-label">درباره‌ی هنرمند</h2>
                <p class="profile-bio-text" id="artist-bio">{{ $artist->description }}</p>
            </div>
        @endif
    </div>

    <h2 style="font-size: 18px">آثار ({{ number_format($posts->total()) }})</h2>

    @if ($posts->isEmpty())
        <div class="empty">
            <x-site.icon name="feather" />
            <div>هنوز اثری از این هنرمند منتشر نشده است.</div>
        </div>
    @else
        <div class="grid grid-4" id="artist-posts-list">
            @include('site.partials.post-items', ['posts' => $posts, 'type' => null, 'showType' => true])
        </div>

        @include('site.partials.load-more', ['paginator' => $posts, 'target' => '#artist-posts-list'])
    @endif
</div>

<script>
    (function () {
        var box = document.querySelector('[data-bio]');
        if (!box) return;
        var text = box.querySelector('.profile-bio-text');
        var btn = box.querySelector('.profile-bio-toggle');
        if (!text || !btn) return;

        function check() {
            if (box.classList.contains('is-open')) return;
            btn.hidden = !(text.scrollHeight > text.clientHeight + 1);
        }

        btn.addEventListener('click', function () {
            var open = box.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open);
            btn.querySelector('[data-more]').hidden = open;
            btn.querySelector('[data-less]').hidden = !open;
            if (!open) check();
        });

        window.addEventListener('load', check);
        window.addEventListener('resize', check);
        check();
    })();
</script>
@endsection
