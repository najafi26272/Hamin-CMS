<div class="audio-player audio-player-home" data-audio-card>

    <div class="audio-player-cover">
        <a href="{{ $post->url }}"
           aria-label="مشاهده {{ $post->title }}">
            @if ($post->image_url)
                <img src="{{ $post->image_url }}"
                     alt="{{ $post->title }}"
                     loading="lazy">
            @else
                <span class="placeholder">
                    <x-site.icon name="music"/>
                </span>
            @endif
        </a>
    </div>

    <div class="audio-home-player">
        @if ($post->audio_source)
            <div class="audio-player-controls">
                <button type="button"
                        class="audio-play"
                        aria-label="پخش و توقف">
                    <x-site.icon name="play" class="icon i-play"/>
                    <x-site.icon name="pause" class="icon i-pause"/>
                </button>

                @include('site.partials.wave', [
                    'seed' => $post->id,
                    'bars' => 80
                ])
            </div>

            <div class="audio-player-time">
                <span class="audio-current">0:00</span>
                <span class="audio-time">0:00</span>
            </div>

            <audio src="{{ $post->audio_source }}"
                   preload="metadata"></audio>
        @else
            <p class="media-missing-inline">
                <x-site.icon name="music"/>
                فایل صوتی این اثر هنوز بارگذاری نشده است.
            </p>
        @endif
    </div>

    <div class="audio-home-details">
        <a href="{{ $post->url }}"
           class="audio-player-title audio-home-title">
            {{ $post->title }}
        </a>

        @if ($post->creator_name)
            <div class="audio-creator">{{ $post->creator_name }}</div>
        @endif
    </div>

</div>
