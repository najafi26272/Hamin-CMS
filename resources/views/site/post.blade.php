@extends('layouts.site')

@section('title', $post->title)
@section('description', $post->excerpt(160) ?: $post->title)

@push('head')
    <meta property="og:title" content="{{ $post->title }}">
    <meta property="og:type"
          content="{{ $post->type === 'video' ? 'video.other' : ($post->type === 'audio' ? 'music.song' : 'article') }}">
    <meta property="og:url" content="{{ $post->url }}">
    @if ($cover)
        <meta property="og:image" content="{{ $cover }}">
    @endif
@endpush

@php
    $cfg = $post->typeConfig();
    $isArtist = $post->user?->artist_status === 'approved';
    $hasContent = trim(strip_tags((string) $post->content)) !== '';
    $published = jdate($post->published_at->copy()->setTimezone('Asia/Tehran'));
    $shareUrl = $post->url;
    $articleCategory = $post->isArticle()
        ? ($post->categories->firstWhere('slug', rawurldecode((string) request()->route('section'))) ?? $post->categories->first())
        : null;
@endphp

@section('content')
    <div class="container page">
        <ol class="breadcrumb">
            <li><a href="{{ route('site.home') }}">خانه</a></li>
            <li>
                @if ($post->isArticle() && $articleCategory)
                    <a href="{{ $articleCategory->url }}">{{ $articleCategory->name }}</a>
                @else
                    <a href="{{ $post->isArticle() ? route('site.articles') : \App\Models\Post::artworkUrl($post->type) }}">{{ $cfg['label'] }}</a>
                @endif
            </li>
            <li aria-current="page">{{ \Illuminate\Support\Str::limit($post->title, 50) }}</li>
        </ol>

        <div class="post-layout">
            <div>
                <article class="post-article post-{{ $post->type }}">
                    <header class="post-header">
                        @if ($post->isArtwork())
                            <span class="post-type"><x-site.icon :name="$cfg['icon']"/> {{ $cfg['label'] }}</span>
                        @endif
                        <h1 class="post-title">{{ $post->title }}</h1>
                        <div class="post-meta">
                            @if ($post->isArtwork() && $post->creator_name)

                                <span><x-site.icon
                                        name="user"/> {{ $cfg['creator'] ?? 'صاحب اثر' }}: <strong>{{ $post->creator_name }}</strong></span>
                            @endif

                            @if ($post->isArtwork() && $post->coArtists->isNotEmpty())
                                <span><x-site.icon name="users"/> هم آفرینان:
        @foreach ($post->coArtists as $coArtist)
                                        <a href="{{ route('site.artist', $coArtist->username) }}"><strong>{{ $coArtist->first_name }} {{ $coArtist->last_name }}</strong></a>@if (! $loop->last)
                                            ،
                                        @endif
                                    @endforeach
    </span>
                            @endif
                            <span><x-site.icon name="calendar"/> {{ $published->format('j F Y') }}</span>
                            <span><x-site.icon name="eye"/> {{ number_format($post->views_count) }} بازدید</span>
                        </div>
                    </header>

                    {{-- ================= محتوای اصلی بر اساس نوع ================= --}}
                    @switch($post->type)

                        @case('visual')
                            @php
                                $artwork = $post->image_url ?: (($media && ! $post->media_is_zip) ? $media['url'] : null);
                                $gallery = collect([$artwork])
                                    ->merge($post->images->pluck('url'))
                                    ->filter()
                                    ->unique()
                                    ->values();
                                $mainImage = $gallery->first();
                            @endphp
                            @if ($mainImage)
                                <figure class="post-media is-image {{ $gallery->count() > 1 ? 'artwork-gallery' : '' }}" @if ($gallery->count() > 1) data-artwork-gallery @endif>
                                    <a href="{{ $mainImage }}" target="_blank" rel="noopener" title="نمایش در اندازه اصلی" class="artwork-gallery-main">
                                        <img src="{{ $mainImage }}"
                                             data-gallery-main
                                             alt="{{ $post->title }}{{ $post->creator_name ? ' — اثر '.$post->creator_name : '' }}">
                                    </a>

                                    @if ($gallery->count() > 1)
                                        <div class="artwork-gallery-thumbs" role="list">
                                            @foreach ($gallery as $gUrl)
                                                <button type="button"
                                                        @class(['artwork-thumb', 'active' => $loop->first])
                                                        data-gallery-thumb="{{ $gUrl }}"
                                                        aria-label="تصویر {{ $loop->iteration }}">
                                                    <img src="{{ $gUrl }}" alt="" loading="lazy">
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <figcaption>
                                        @if ($post->media_is_zip)
                                            این اثر در قالب فایل فشرده ارائه شده است؛ برای دریافت آن از دکمه‌ی «دریافت فایل اصلی» استفاده کنید.
                                        @else
                                            برای دیدن تصویر در اندازه اصلی روی آن کلیک کنید.
                                        @endif
                                    </figcaption>
                                </figure>
                            @else
                                @include('site.partials.media-missing', ['icon' => 'image', 'text' => 'تصویر این اثر هنوز بارگذاری نشده است.'])
                            @endif
                            @break

                        @case('audio')
                            @php($audioSrc = $post->audio_source)
                            <div class="audio-player" data-audio-card>
                                <div class="audio-player-cover">
                                    @if ($cover)
                                        <img src="{{ $cover }}" alt="{{ $post->title }}">
                                    @else
                                        <span class="placeholder"><x-site.icon name="music"/></span>
                                    @endif
                                </div>
                                <div class="audio-player-body">
                                    <div class="audio-player-title">{{ $post->title }}</div>
                                    @if ($post->creator_name)
                                        <div class="audio-creator">{{ $post->creator_name }}</div>
                                    @endif

                                    @if ($audioSrc)
                                        <div class="audio-player-controls">
                                            <button type="button" class="audio-play" aria-label="پخش و توقف">
                                                <x-site.icon name="play" class="icon i-play"/>
                                                <x-site.icon name="pause" class="icon i-pause"/>
                                            </button>
                                            @include('site.partials.wave', ['seed' => $post->id, 'bars' => 80])
                                        </div>
                                        <div class="audio-player-time">
                                            <span class="audio-current">0:00</span>
                                            <span class="audio-time">0:00</span>
                                        </div>
                                        <audio src="{{ $audioSrc }}" preload="metadata"></audio>
                                    @else
                                        <p class="media-missing-inline">
                                            <x-site.icon name="music"/>
                                            فایل صوتی این اثر هنوز بارگذاری نشده است.
                                        </p>
                                    @endif
                                </div>
                            </div>
                            @break

                        @case('video')
                            @if ($media)
                                <div class="post-media is-video">
                                    <video src="{{ $media['url'] }}" controls preload="metadata" playsinline
                                           controlslist="nodownload" @if ($cover) poster="{{ $cover }}" @endif>
                                        مرورگر شما از پخش ویدیو پشتیبانی نمی‌کند.
                                    </video>
                                </div>
                            @elseif ($post->aparat_hash)
                                <div class="post-media is-video">
                                    <iframe style="width: 100%; height: 100%"
                                            src="https://www.aparat.com/video/video/embed/videohash/{{ $post->aparat_hash }}/vt/frame"
                                            allowfullscreen
                                            loading="lazy">
                                    </iframe>
                                </div>
                            @else
                                @include('site.partials.media-missing', ['icon' => 'film', 'text' => 'فایل ویدیوی این اثر هنوز بارگذاری نشده است.', 'background' => $cover])
                            @endif

                            @break

                            {{-- شعر و اخبار: تصویر شاخص (در شعر کوچک‌تر و کنار متن) --}}
                        @default
                            @if ($cover)
                                <figure @class(['post-media is-image', 'is-poster' => $post->type === 'poem'])>
                                    <img src="{{ $cover }}" alt="{{ $post->title }}">
                                </figure>
                            @endif
                    @endswitch

                    {{-- ================= متن ================= --}}
                    @if ($hasContent)
                        <section @class(['post-content', 'is-poem' => $post->type === 'poem' || ($post->type === 'audio' && $looksLikePoem)])>
                            @if ($post->type !== 'article')
                                <h2 class="content-label">{{ $post->type === 'audio' && $looksLikePoem ? 'متن شعر' : $cfg['content_label'] }}</h2>
                            @endif
                            {!! \App\Support\HtmlSanitizer::clean($post->content) !!}
                            @if ($post->type === 'poem' && $post->creator_name)
                                <p class="poem-signature">— {{ $post->creator_name }}</p>
                            @endif
                        </section>
                    @else
                        <div style="height: 26px"></div>
                    @endif

                    @if ($post->categories->isNotEmpty() || $post->tags->isNotEmpty())
                        <footer class="post-footer">
                            @foreach ($post->categories as $category)
                                <a href="{{ $category->url }}"
                                   class="chip is-teal">
                                    <x-site.icon name="folder"/> {{ $category->name }}</a>
                            @endforeach
                            @foreach ($post->tags as $tag)
                                <a href="{{ route('site.posts', ['tag' => $tag->slug]) }}"
                                   class="chip"># {{ $tag->name }}</a>
                            @endforeach
                        </footer>
                    @endif
                </article>

                {{-- ================= دیدگاه‌ها ================= --}}
                <section class="comments" id="comments">
                    <h2>
                        <x-site.icon name="message"/>
                        دیدگاه‌ها <small
                            style="color: var(--muted); font-weight: 400">({{ number_format($comments->count()) }}
                            )</small></h2>

                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif

                    @forelse ($comments as $comment)
                        <div class="comment">
                            <div class="comment-head">
                                <strong>{{ $comment->name }}</strong>
                                <span>{{ jdate($comment->created_at->copy()->setTimezone('Asia/Tehran'))->ago() }}</span>
                            </div>
                            <p>{{ $comment->body }}</p>
                            @foreach ($comment->replies as $reply)
                                <div class="reply">
                                    <div class="comment-head">
                                        <strong>{{ $reply->name }} @if ($reply->isAdminReply())
                                                <span class="badge-admin">هامین</span>
                                            @endif</strong>
                                        <span>{{ jdate($reply->created_at->copy()->setTimezone('Asia/Tehran'))->ago() }}</span>
                                    </div>
                                    <p>{{ $reply->body }}</p>
                                </div>
                            @endforeach
                        </div>
                    @empty
                        <p style="color: var(--muted)">هنوز دیدگاهی ثبت نشده است. اولین نفر باشید!</p>
                    @endforelse

                    <form action="{{ route('site.comments.store', $post) }}" method="post" class="form-box"
                          style="margin-top: 18px">
                        @csrf
                        <h3 style="font-size: 16px">دیدگاه خود را بنویسید</h3>
                        {{-- فیلد مخفی ضد ربات --}}
                        <input type="text" name="website" tabindex="-1" autocomplete="off" class="sr-only"
                               aria-hidden="true">

                        <div class="form-row">
                            <div class="field">
                                <label for="c-name">نام</label>
                                <input type="text" id="c-name" name="name"
                                       class="input @error('name') is-invalid @enderror"
                                       value="{{ old('name', auth()->check() ? auth()->user()->first_name.' '.auth()->user()->last_name : '') }}"
                                       required maxlength="100">
                                @error('name')
                                <div class="error">{{ $message }}</div> @enderror
                            </div>
                            <div class="field">
                                <label for="c-contact">ایمیل یا شماره تماس <small style="color: var(--muted)">(نمایش
                                        داده نمی‌شود)</small></label>
                                <input type="text" id="c-contact" name="contact"
                                       class="input input-ltr @error('contact') is-invalid @enderror"
                                       value="{{ old('contact', auth()->user()?->email ?? auth()->user()?->mobile) }}"
                                       required maxlength="150">
                                @error('contact')
                                <div class="error">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="field">
                            <label for="c-body">متن دیدگاه</label>
                            <textarea id="c-body" name="body" class="input @error('body') is-invalid @enderror" required
                                      maxlength="2000">{{ old('body') }}</textarea>
                            @error('body')
                            <div class="error">{{ $message }}</div> @enderror
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <x-site.icon name="send"/>
                            ارسال دیدگاه
                        </button>
                    </form>
                </section>
            </div>

            {{-- ================= ستون کناری ================= --}}
            <aside>
                {{-- مشخصات اثر --}}
                <div class="sidebar-box">
                    <h3>مشخصات {{ $post->type === 'article' ? 'نوشته' : 'اثر' }}</h3>
                    <dl class="facts">
                        @if ($post->isArtwork())
                            <div>
                                <dt>نوع</dt>
                                <dd>{{ $cfg['label'] }}</dd>
                            </div>
                        @endif
                        @if ($post->isArtwork() && $post->creator_name)
                            <div>
                                <dt>{{ $cfg['creator'] ?? 'صاحب اثر' }}</dt>
                                <dd>{{ $post->creator_name }}</dd>
                            </div>
                        @endif
                        @if ($media)
                            @if (in_array($post->type, ['audio', 'video'], true))
                                <div>
                                    <dt>مدت</dt>
                                    <dd data-media-duration>—</dd>
                                </div>
                            @endif
                            @if ($media['dimensions'])
                                <div>
                                    <dt>ابعاد</dt>
                                    <dd>{{ $media['dimensions'] }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>قالب فایل</dt>
                                <dd>{{ $media['format'] }}</dd>
                            </div>
                            @if ($media['size'])
                                <div>
                                    <dt>حجم</dt>
                                    <dd>{{ $media['size'] }}</dd>
                                </div>
                            @endif

                        @endif
                        <div>
                            <dt>تاریخ انتشار</dt>
                            <dd>{{ $published->format('j F Y') }}</dd>
                        </div>
                        <div>
                            <dt>بازدید</dt>
                            <dd>{{ number_format($post->views_count) }}</dd>
                        </div>
                        <div>
                            <dt>دیدگاه</dt>
                            <dd>{{ number_format($comments->count()) }}</dd>
                        </div>
                    </dl>

                    @if ($post->hasDownload())
                        <div class="post-download-wrap">
                            @include('site.partials.download-button')
                        </div>
                    @endif

                    @if ($post->isArtwork() || $post->hasDownload())
                        @include('site.partials.login-dialog')
                    @endif
                </div>

                @if ($post->isArtwork() && $post->user && $isArtist)
                    <div class="sidebar-box">
                        <h3>هنرمند</h3>
                        <a href="{{ route('site.artist', $post->user->username) }}" class="author-box">
                            <img src="{{ $post->user->avatar_url }}" alt="">
                            <div>
                                <div class="name">{{ $post->user->first_name }} {{ $post->user->last_name }}</div>
                                <div class="sub">{{ $post->user->artSpecialties->pluck('name')->join('، ') }}</div>
                            </div>
                        </a>
                    </div>
                @endif

                @if ($post->isArtwork() && $post->coArtists->isNotEmpty())
                    <div class="sidebar-box">
                        <h3>هم آفرینان</h3>
                        @foreach ($post->coArtists as $coArtist)
                            <a href="{{ route('site.artist', $coArtist->username) }}" class="author-box"
                               style="padding: 12px 0; @unless ($loop->first) border-top: 1px solid rgba(128, 128, 128, .18); @endunless">
                                <img src="{{ $coArtist->avatar_url }}" alt="">
                                <div>
                                    <div class="name">{{ $coArtist->first_name }} {{ $coArtist->last_name }}</div>
                                    <div class="sub">{{ $coArtist->artSpecialties->pluck('name')->join('، ') }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="sidebar-box">
                    <h3>اشتراک‌گذاری</h3>
                    <div class="share">
                        <a href="https://eitaa.com/share/url?url={{ urlencode($shareUrl) }}&text={{ urlencode($post->title) }}"
                           target="_blank" rel="noopener" title="ایتا" aria-label="اشتراک‌گذاری در ایتا"
                           class="share-messenger" style="--brand: #ef7f1a">
                            <img src="{{ asset('assets/front/images/messengers/eitaa.svg') }}" alt="ایتا" loading="lazy">
                        </a>
                        <a href="https://ble.ir/share/url?url={{ urlencode($shareUrl) }}&text={{ urlencode($post->title) }}"
                           target="_blank" rel="noopener" title="بله" aria-label="اشتراک‌گذاری در بله"
                           class="share-messenger" style="--brand: #00b894">
                            <img src="{{ asset('assets/front/images/messengers/bale.svg') }}" alt="بله" loading="lazy">
                        </a>
                        <a href="https://web.rubika.ir/"
                           target="_blank" rel="noopener" title="روبیکا" aria-label="اشتراک‌گذاری در روبیکا"
                           class="share-messenger" style="--brand: #6c2bd9"
                           data-share-fallback="روبیکا"
                           data-share-url="{{ $shareUrl }}"
                           data-share-title="{{ $post->title }}">
                            <img src="{{ asset('assets/front/images/messengers/rubika.svg') }}" alt="روبیکا" loading="lazy">
                        </a>
                        <a href="https://t.me/share/url?url={{ urlencode($shareUrl) }}&text={{ urlencode($post->title) }}"
                           target="_blank" rel="noopener" title="تلگرام" aria-label="اشتراک‌گذاری در تلگرام"
                           class="share-messenger" style="--brand: #229ed9">
                            <img src="{{ asset('assets/front/images/messengers/telegram.svg') }}" alt="تلگرام" loading="lazy">
                        </a>
                        <a href="https://web.splus.ir/"
                           target="_blank" rel="noopener" title="سروش" aria-label="اشتراک‌گذاری در سروش"
                           class="share-messenger" style="--brand: #1da1f2"
                           data-share-fallback="سروش"
                           data-share-url="{{ $shareUrl }}"
                           data-share-title="{{ $post->title }}">
                            <img src="{{ asset('assets/front/images/messengers/soroush.svg') }}" alt="سروش" loading="lazy">
                        </a>
                        <button type="button" data-copy="{{ $shareUrl }}" title="کپی لینک">
                            <x-site.icon name="link"/>
                            <span>کپی لینک</span></button>
                    </div>
                    <p class="share-note" data-share-note hidden aria-live="polite"></p>
                </div>

                @if ($related->isNotEmpty())
                    <div class="sidebar-box">
                        <h3>{{ $cfg['label'] }}</h3>
                        <ul class="mini-list">
                            @foreach ($related as $item)
                                <li>
                                    <a href="{{ $item->url }}" class="mini-item">
                                    <span class="thumb">
                                        @if ($item->image_url || ($item->type === 'visual' && $item->media_url && ! $item->media_is_zip))
                                            <img src="{{ $item->image_url ?? $item->media_url }}" alt="" loading="lazy">
                                        @else
                                            <span class="placeholder"><x-site.icon :name="$item->typeConfig()['icon']"/></span>
                                        @endif
                                    </span>
                                        <span>
                                        <span class="title">{{ $item->title }}</span><br>
                                        <span
                                            class="sub">{{ $item->creator_name ?: jdate($item->published_at->copy()->setTimezone('Asia/Tehran'))->format('j F Y') }}</span>
                                    </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endsection
