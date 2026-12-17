@extends('layouts.site')

@section('content')
    <div class="container home-page">

        {{-- اسلایدر --}}
        @if($sliders->count() != 0)
            <section class="hero">
                <div class="slider" data-slider>
                    @forelse ($sliders as $slider)
                        <div @class(['slide', 'active' => $loop->first])>
                            @if ($slider->link)
                                <a href="{{ $slider->link }}" aria-label="{{ $slider->title }}">
                                    @endif
                                    <img src="{{ $slider->image_url }}" alt="{{ $slider->title }}"
                                         @unless($loop->first) loading="lazy" @endunless>
                                    @if ($slider->link)
                                </a>
                            @endif
                        </div>
                    @empty
                        <div class="hero-fallback">
                            <img src="{{ \App\Models\Setting::faviconUrl() }}" alt="">
                            <h1 style="margin: 0; font-size: 22px">{{ \App\Models\Setting::siteTitle() }}</h1>
                            <p>خانه‌ای برای نگاره‌ها، نواها، نماها و سروده‌ها</p>
                        </div>
                    @endforelse

                    @if ($sliders->count() > 1)
                        <button type="button" class="slider-arrow prev" aria-label="قبلی">
                            <x-site.icon name="chevron-right"/>
                        </button>
                        <button type="button" class="slider-arrow next" aria-label="بعدی">
                            <x-site.icon name="chevron-left"/>
                        </button>
                        <div class="slider-dots">
                            @foreach ($sliders as $slider)
                                <button type="button"
                                        @class(['active' => $loop->first]) aria-label="اسلاید {{ $loop->iteration }}"></button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        @endif


        {{-- قالب‌های محتوایی: هر باکس به لیست همان قالب می‌رود --}}
        @php
            $typeBoxes = [
                'poem' => ['icon' => 'feather', 'text' => 'سروده‌ها و ادبیات', 'tone' => 'teal'],
                'visual' => ['icon' => 'image', 'text' => 'پوستر، عکس، نقاشی و گرافیک', 'tone' => 'orange'],
                'audio' => ['icon' => 'music', 'text' => 'موسیقی و صوت', 'tone' => 'teal'],
                'video' => ['icon' => 'film', 'text' => 'فیلم و ویدئو', 'tone' => 'orange'],
            ];
        @endphp
        <nav class="type-boxes" aria-label="قالب‌های محتوایی">
            @foreach ($typeBoxes as $type => $box)
                <a href="{{ \App\Models\Post::artworkUrl($type) }}" class="type-box type-box-{{ $box['tone'] }}">
                    <span class="type-box-icon"><x-site.icon :name="$box['icon']"/></span>
                    <span class="type-box-body">
                    <strong>{{ \App\Models\Post::TYPES[$type]['label'] }}</strong>
                    <small style="font-size:  11.5px">{{ $box['text'] }}</small>
                </span>
                    <span class="type-box-count">{{ $typeCounts[$type] ?? 0 }} اثر</span>
                    <x-site.icon name="chevron-left" class="type-box-arrow"/>
                </a>
            @endforeach
        </nav>


        @if ($artists->isNotEmpty())
            @php
                $artistsCount = $artists->count();
            @endphp
            <section class="section artists-section" style="background: white">
                <div class="section-head">
                    <h2>خانواده هامین</h2>
                    <a href="{{ route('site.artists') }}" class="more">مشاهده همه
                        <x-site.icon name="chevron-left"/>
                    </a>
                </div>

                <div class="artists-slider" data-artists-slider data-interval="3000">
                    <button type="button" class="artists-arrow prev" aria-label="قبلی">
                        <x-site.icon name="chevron-right"/>
                    </button>

                    <div class="artists-viewport" aria-label="لیست هنرمندان">
                        @foreach ($artists as $artist)
                            @php
                                $u = $artist->user;
                                $fullName = trim(($u?->first_name ?? '') . ' ' . ($u?->last_name ?? ''));
                                // فاصله از وسط: هنرمند اول وسط است و بقیه به ترتیب کنارش
                                $d = $loop->index > $artistsCount / 2 ? $loop->index - $artistsCount : $loop->index;
                                $specialties = $u?->artSpecialties?->pluck('name')->filter()->join('، ');
                            @endphp
                            <a href="{{ $u ? route('site.artist', $u->username) : '#' }}"
                               data-dist="{{ abs($d) }}" style="--d: {{ $d }}"
                                @class(['artists-card', 'artists-tone-' . ($loop->odd ? 'orange' : 'teal')])>
                        <span class="artists-avatar">
                            @if ($u?->avatar)
                                <img src="{{ $u->avatar_url }}" alt="{{ $fullName }}" loading="lazy">
                            @else
                                <span class="artists-initial"
                                      aria-hidden="true">{{ mb_substr($fullName ?: (string) $u?->username, 0, 1) }}</span>
                            @endif
                        </span>
                                <strong class="artists-name">{{ $fullName }}</strong>
                                <span class="artists-role">{{ $specialties }}</span>
                            </a>
                        @endforeach
                    </div>

                    <button type="button" class="artists-arrow next" aria-label="بعدی">
                        <x-site.icon name="chevron-left"/>
                    </button>
                </div>
            </section>

            <script>
                document.querySelectorAll('[data-artists-slider]').forEach(function (root) {
                    var viewport = root.querySelector('.artists-viewport');
                    var cards = Array.prototype.slice.call(root.querySelectorAll('.artists-card'));
                    var prevBtn = root.querySelector('.artists-arrow.prev');
                    var nextBtn = root.querySelector('.artists-arrow.next');
                    var n = cards.length;
                    var interval = parseInt(root.getAttribute('data-interval'), 10) || 3000;
                    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    var active = 0;
                    var timer = null;

                    // فاصله‌ی هر کارت از کارت وسط (منفی/مثبت)؛ چرخه‌ی بی‌پایان
                    function offset(i) {
                        var d = (((i - active) % n) + n) % n;
                        if (d > n / 2) d -= n;
                        return d;
                    }

                    var prevD = cards.map(function (c, i) {
                        return offset(i);
                    });

                    function half() {
                        return parseInt(getComputedStyle(root).getPropertyValue('--half'), 10) || 2;
                    }

                    function render() {
                        var h = half();
                        cards.forEach(function (card, i) {
                            var d = offset(i);
                            var jump = Math.abs(d - prevD[i]) > 1; // کارتی که از یک سمت به سمت دیگر می‌پرد، بدون انیمیشن
                            var hidden = Math.abs(d) > h;
                            if (jump) card.style.transition = 'none';
                            card.style.setProperty('--d', d);
                            card.setAttribute('data-dist', Math.abs(d));
                            card.setAttribute('aria-hidden', hidden ? 'true' : 'false');
                            card.tabIndex = hidden ? -1 : 0;
                            prevD[i] = d;
                            if (jump) {
                                void card.offsetWidth;
                                card.style.transition = '';
                            }
                        });
                    }

                    function stop() {
                        if (timer) {
                            clearInterval(timer);
                            timer = null;
                        }
                    }

                    function start() {
                        stop();
                        if (reduceMotion || n < 2) return;
                        timer = setInterval(function () {
                            move(1);
                        }, interval);
                    }

                    function move(step) {
                        active = (active + step + n) % n;
                        render();
                    }

                    function go(step) {
                        move(step);
                        start();
                    }

                    if (n < 2) {
                        root.classList.add('is-static');
                    }

                    // «قبلی» سمت راست و «بعدی» سمت چپ است (راست‌چین)
                    prevBtn.addEventListener('click', function () {
                        go(-1);
                    });
                    nextBtn.addEventListener('click', function () {
                        go(1);
                    });

                    // کلیک روی هنرمندِ کنار، اول او را به وسط می‌آورد؛ کلیک روی وسطی وارد صفحه‌ی هنرمند می‌شود
                    cards.forEach(function (card, i) {
                        card.addEventListener('click', function (e) {
                            var d = offset(i);
                            if (d !== 0 && Math.abs(d) <= half()) {
                                e.preventDefault();
                                active = i;
                                render();
                                start();
                            }
                        });
                    });

                    // توقف خودکار هنگام هاور/فوکوس/لمس
                    root.addEventListener('mouseenter', stop);
                    root.addEventListener('mouseleave', start);
                    root.addEventListener('focusin', stop);
                    root.addEventListener('focusout', start);

                    // کشیدن با انگشت در موبایل
                    var startX = null;
                    viewport.addEventListener('touchstart', function (e) {
                        startX = e.touches[0].clientX;
                        stop();
                    }, {passive: true});
                    viewport.addEventListener('touchend', function (e) {
                        if (startX !== null) {
                            var dx = e.changedTouches[0].clientX - startX;
                            if (Math.abs(dx) > 40) go(dx > 0 ? 1 : -1);
                            else start();
                        }
                        startX = null;
                    });

                    document.addEventListener('visibilitychange', function () {
                        if (document.hidden) stop(); else start();
                    });
                    window.addEventListener('resize', render);

                    render();
                    start();
                });
            </script>
        @endif

        {{-- سروده‌ها --}}
        @if ($poems->isNotEmpty())
            <section class="section">
                @include('site.partials.section-head', ['title' => 'سروده‌ها', 'type' => 'poem'])
                <div class="grid grid-4">
                    @foreach ($poems as $post)
                        @include('site.partials.post-card')
                    @endforeach
                </div>
            </section>
        @endif

        {{-- نگاره‌ها --}}
        @if ($visuals->isNotEmpty())
            <section class="section">
                @include('site.partials.section-head', ['title' => 'نگاره‌ها', 'type' => 'visual'])
                <div class="grid grid-4 grid-visual">
                    @foreach ($visuals as $post)
                        @include('site.partials.post-card')
                    @endforeach
                </div>
            </section>
        @endif



        {{-- نواها --}}
        @if ($audios->isNotEmpty())
            <section class="section">
                @include('site.partials.section-head', ['title' => 'نواها', 'type' => 'audio'])
                <div class="grid grid-2">
                    @foreach ($audios as $post)
                        @include('site.partials.audio-card-home')
                    @endforeach
                </div>
            </section>
        @endif


        {{-- نماها --}}
        @if ($videos->isNotEmpty())
            <section class="section">
                @include('site.partials.section-head', ['title' => 'نماها', 'type' => 'video'])
                <div class="grid grid-2">
                    @foreach ($videos as $post)
                        @include('site.partials.post-card')
                    @endforeach
                </div>
            </section>
        @endif



        @if ($visuals->isEmpty() && $audios->isEmpty() && $videos->isEmpty() && $poems->isEmpty())
            <div class="section empty">
                <x-site.icon name="feather"/>
                <div>هنوز اثری منتشر نشده است.</div>
            </div>
        @endif

        @if ($articles->isNotEmpty())
            <section class="section home-articles">
                <div class="section-head">
                    <h2>خواندنی‌ها</h2>
                    <a href="{{ route('site.category.legacy' , ['category'=>'blog']) }}" class="more"><span>مشاهده همه</span> <x-site.icon name="chevron-left"/></a>
                </div>
                <div class="grid grid-4">
                    @foreach ($articles as $post)
                        @include('site.partials.post-card')
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
