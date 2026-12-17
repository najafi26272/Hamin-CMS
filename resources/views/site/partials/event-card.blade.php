
{{-- کارت رویداد — $event --}}
@php($timings = ['upcoming' => 'پیش رو', 'ongoing' => 'در حال برگزاری', 'finished' => 'پایان یافته'])

<article class="card event-card">
    <a href="{{ route('site.invitation', $event) }}" class="card-media" aria-label="{{ $event->title }}">
        @if ($event->poster_url)
            <img src="{{ $event->poster_url }}" alt="{{ $event->title }}" loading="lazy">
        @else
            <span class="placeholder">
                <x-site.icon name="calendar"/>
            </span>
        @endif

        @unless ($listView ?? false)
            <span class="event-date">{{ $event->jalali('starts_at', 'j F') }}</span>
        @endunless
    </a>

    <div class="card-body">
        <h3 class="card-title">
            <a href="{{ route('site.invitation', $event) }}">{{ $event->title }}</a>
        </h3>

        <div class="event-description">
            {!! $event->description !!}
        </div>

        @if ($listView ?? false)
            <ul class="event-facts">
                <li>
                    <x-site.icon name="calendar"/>
                    <span>
                        {{ $event->jalali('starts_at', 'l j F Y') }}
                        الی
                        {{ $event->jalali('ends_at', 'l j F Y') }}
                    </span>
                </li>
            </ul>
        @endif

        <div class="event-card-foot">
            <span class="timing timing-{{ $event->timing }}">
                {{ $timings[$event->timing] }}
            </span>

            <a href="{{ route('site.invitation', $event) }}"
               rel="noopener noreferrer"
               class="event-join-sm">
                مشاهده
            </a>
        </div>
    </div>
</article>
