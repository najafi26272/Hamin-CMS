
@php
    $cfg = $post->typeConfig();
    $artistUser = $post->user;
    $artistProfileUrl = ($artistUser?->artist_status === 'approved' && $artistUser?->username)
        ? route('site.artist', $artistUser->username)
        : null;
    $artistAvatarUrl = $artistUser?->avatar_url ?? asset('assets/admin/images/faces/pro.png');
    $cardLayout = is_array($display ?? null) ? ($display['layout'] ?? 'vertical') : 'vertical';
    $showCardDate = is_array($display ?? null) ? (bool) ($display['show_date'] ?? true) : true;
    $showCardExcerpt = is_array($display ?? null) ? (bool) ($display['show_excerpt'] ?? false) : false;
@endphp

<article @class([
    'card',
    'card-poem' => $post->type === 'poem',
    'card-visual' => $post->type === 'visual',
    'card-video' => $post->type === 'video',
    'card-article' => $post->isArticle(),
    'card-horizontal' => $cardLayout === 'horizontal',
])>

    @if ($post->type === 'poem')
        <div class="card-body">
            <a href="{{ $post->url }}" class="poem-card-link">
                <div class="poem-heading">
                    <span class="poem-icon">
                        <x-site.icon :name="$cfg['icon']"/>
                    </span>

                    <div class="poem-info">
                        <h3 class="card-title">
                            {{ $post->title }}
                        </h3>
                    </div>
                </div>

                <p class="poem-excerpt">
                    {{ $post->excerpt(260) }}
                </p>
            </a>

            @if ($post->creator_name)
                <div class="card-artist-foot">
                    @if ($artistProfileUrl)
                        <a href="{{ $artistProfileUrl }}" class="card-artist">
                            <img src="{{ $artistAvatarUrl }}" alt="{{ $post->creator_name }}" class="card-artist-avatar"
                                 loading="lazy">
                            <span class="card-artist-name">{{ $post->creator_name }}</span>
                        </a>
                    @else
                        <span class="card-artist">
                            <img src="{{ $artistAvatarUrl }}" alt="{{ $post->creator_name }}" class="card-artist-avatar"
                                 loading="lazy">
                            <span class="card-artist-name">{{ $post->creator_name }}</span>
                        </span>
                    @endif
                </div>
            @endif
        </div>
    @else
        {{-- کارت سایر مطالب --}}
        <div class="card-media">
            <a href="{{ $post->url }}" class="card-media-link" aria-label="{{ $post->title }}">
                @if ($post->image_url || ($post->type === 'visual' && $post->media_url))
                    <img
                        src="{{ $post->image_url ?? $post->media_url }}"
                        alt="{{ $post->title }}"
                        loading="lazy"
                    >
                @else
                    <span class="placeholder">
                    <x-site.icon :name="$cfg['icon']"/>
                </span>
                @endif

                @if ($post->type === 'video')
                    <span class="play-badge">
                    <x-site.icon name="play"/>
                </span>
                @endif

                @if ($showType ?? false)
                    <span class="card-type">{{ $cfg['label'] }}</span>
                @endif
            </a>

        </div>

        <div class="card-body">
            <h3 class="card-title">
                <a href="{{ $post->url }}">
                    {{ $post->title }}
                </a>
            </h3>

            @if ($showCardExcerpt)
                @php($cardExcerpt = $post->excerpt(140))
                @if ($cardExcerpt !== '')
                    <p class="card-excerpt">{{ $cardExcerpt }}</p>
                @endif
            @endif

            @if ($post->type === 'visual')
                <div class="card-artist-foot card-visual-foot">
                    @if ($post->creator_name)
                        @if ($artistProfileUrl)
                            <a href="{{ $artistProfileUrl }}" class="card-artist">
                                <img src="{{ $artistAvatarUrl }}" alt="{{ $post->creator_name }}"
                                     class="card-artist-avatar" loading="lazy">
                                <span class="card-artist-name">{{ $post->creator_name }}</span>
                            </a>
                        @else
                            <span class="card-artist">
                                <img src="{{ $artistAvatarUrl }}" alt="{{ $post->creator_name }}"
                                     class="card-artist-avatar" loading="lazy">
                                <span class="card-artist-name">{{ $post->creator_name }}</span>
                            </span>
                        @endif
                    @endif

                </div>
            @else
                @if ($post->isArticle() && $post->creator_name)
                    <div class="card-meta">{{ $post->creator_name }}</div>
                @endif
                @if ((! $post->isArticle() && $post->creator_name) || ($post->type != 'video' && $showCardDate))
                    <div @class(['card-meta', 'card-meta-article' => $post->isArticle()])>
                        @if (! $post->isArticle() && $post->creator_name)
                            <span>{{ $post->creator_name }}</span>
                        @endif
                        @if ($post->type != 'video' && $showCardDate)
                            <span @class(['card-date' => $post->isArticle() || $post->type === 'video'])>
                                {{ jdate($post->published_at->copy()->setTimezone('Asia/Tehran'))->ago() }}
                            </span>
                        @endif
                    </div>
                @endif
            @endif
        </div>
    @endif

</article>
