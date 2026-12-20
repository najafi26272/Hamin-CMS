<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#19786f">
    @php
        $pageTitle = trim($__env->yieldContent('title')) ?: ($title ?? null);
        $siteTitle = \App\Models\Setting::siteTitle();
        $siteDescription = \App\Models\Setting::siteDescription();
        $logoUrl = \App\Models\Setting::logoUrl();
        $footerLogoUrl = \App\Models\Setting::footerLogoUrl();

        $bare = \App\Models\Setting::maintenance() && request()->routeIs('login');

        // منوها (کش می‌شوند و با هر تغییر در پنل خودکار تازه می‌شوند)
        $mainMenu = \App\Models\MenuItem::tree('main');
        $mobileMenu = \App\Models\MenuItem::tree('mobile');
        $footerMenu = \App\Models\MenuItem::tree('footer');
        $hasMobileMenu = $mobileMenu->isNotEmpty();
        $menuHasIcons = $mainMenu->concat($mobileMenu)->concat($footerMenu)
            ->contains(fn ($i) => $i->icon || $i->children->contains(fn ($c) => $c->icon));
    @endphp
    <title>{{ $pageTitle ? $pageTitle.' | ' : '' }}{{ $siteTitle }}</title>
    <meta name="description" content="@yield('description', $siteDescription)">
    <link rel="icon" href="{{ \App\Models\Setting::faviconUrl() }}">
    <link rel="preload" href="{{ asset('assets/front/fonts/Vazirmatn-Variable.woff2') }}" as="font" type="font/woff2"
          crossorigin>
    <link rel="stylesheet"
          href="{{ asset('assets/front/css/site4.css') }}?v={{ filemtime(public_path('assets/front/css/site4.css')) }}">
    @include('layouts.partials.site-fonts')
    @stack('head')
</head>
<body>

@unless ($bare)
    @if (\App\Models\Setting::maintenance() && auth()->check())
        <div class="maintenance-bar">
            حالت توسعه فعال است؛ بازدیدکنندگان صفحه «در حال توسعه» را می‌بینند.
            @can('manage-settings')
                <a href="{{ route('settings.index') }}">تنظیمات سایت</a>
            @endcan
        </div>
    @endif
    <header class="container">
        <div class="site-top">
            <a href="{{ route('site.home') }}" class="site-logo" aria-label="{{ $siteTitle }} - صفحه اصلی">
                <img src="{{ $logoUrl }}" alt="{{ $siteTitle }}">
            </a>

            <div class="top-actions">
                @auth
                    <details class="site-profile">
                        <summary class="panel-link" aria-label="منوی حساب کاربری">
                            <span class="site-profile-arrow" aria-hidden="true"></span>
                            <img src="{{ auth()->user()->avatar_url }}" alt="">
                            <span class="site-profile-name">{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}</span>
                        </summary>
                        <div class="site-profile-menu">
                            <div class="site-profile-header">
                                <img src="{{ auth()->user()->avatar_url }}" alt="">
                                <strong>{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}</strong>
                            </div>
                            <div class="site-profile-links">
                                <a href="{{ route('dashboard') }}"><x-site.icon name="grid"/> ورود به پیشخوان</a>
                                <a href="{{ route('profile.edit', ['user' => auth()->user()]) }}"><x-site.icon name="user"/> ویرایش حساب کاربری</a>
                                <a href="{{ route('logout') }}"><x-site.icon name="log-in"/> خروج</a>
                            </div>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}" class="login">ورود</a>
                    @unless (\App\Models\Setting::maintenance())
                        <a href="{{ route('register') }}" class="register">عضویت</a>
                    @endunless
                @endauth
            </div>
        </div>

        <nav class="site-nav" aria-label="منوی اصلی">
            <button type="button" class="nav-toggle" aria-label="منو" aria-expanded="false">
                <x-site.icon name="menu"/>
            </button>

            <ul @class(['nav-menu', 'nav-menu--desktop' => $hasMobileMenu])>
                @include('layouts.partials.nav-items', ['items' => $mainMenu])
            </ul>

            @if ($hasMobileMenu)
                <ul class="nav-menu nav-menu--mobile">
                    @include('layouts.partials.nav-items', ['items' => $mobileMenu])
                </ul>
            @endif

            <form action="{{ route('site.posts') }}" method="get" class="nav-search" role="search">
                <label for="site-search" class="sr-only">جستجو</label>
                <input type="search" id="site-search" name="q"
                       value="{{ request()->routeIs('site.posts') ? request('q') : '' }}"
                       placeholder="جستجوی اثر، هنرمند و ...">
                <button type="submit" aria-label="جستجو">
                    <x-site.icon name="search"/>
                </button>
            </form>
        </nav>
    </header>
@endunless

<main>
    @yield('content')
    {{ $slot ?? '' }}
</main>

@unless ($bare)
    @php($footerHasGroups = $footerMenu->contains(fn ($i) => $i->children->isNotEmpty()))
    <footer class="site-footer">
        <div @class(['container', 'footer-inner', 'footer-inner--grouped' => $footerHasGroups])>
            <div class="footer-brand">
                <a href="{{ route('site.home') }}"><img src="{{ $footerLogoUrl }}" alt="{{ $siteTitle }}" class="footer-logo"></a>
                @if ($footerHasGroups && $siteDescription)
                    <p class="footer-desc">{{ $siteDescription }}</p>
                @endif
                @if ($footerHasGroups)
                    <div class="footer-social">
                        @include('site.partials.social-links')
                    </div>
                @endif
            </div>

            @if ($footerHasGroups)
                <nav class="footer-columns" aria-label="منوی فوتر">
                    @php($flatFooterItems = $footerMenu->filter(fn ($i) => $i->children->isEmpty()))
                    @foreach ($footerMenu->filter(fn ($i) => $i->children->isNotEmpty()) as $item)
                        <div class="footer-col">
                            <div class="footer-col-title">
                                @if ($item->type === 'url' && $item->url)
                                    <a href="{{ $item->href }}"
                                       @class(['active' => $item->isCurrent()])
                                       @if ($item->target === '_blank') target="_blank" rel="noopener" @endif>
                                        @include('layouts.partials.menu-label', ['item' => $item])
                                    </a>
                                @else
                                    <span>@include('layouts.partials.menu-label', ['item' => $item])</span>
                                @endif
                            </div>
                            <ul class="footer-col-list">
                                @foreach ($item->children as $child)
                                    <li>
                                        @if ($child->type === 'url' && $child->url)
                                            <a href="{{ $child->href }}"
                                               @class(['active' => $child->isCurrent()])
                                               @if ($child->target === '_blank') target="_blank" rel="noopener" @endif
                                               @unless ($child->title) aria-label="{{ $child->label }}" @endunless>
                                                @include('layouts.partials.menu-label', ['item' => $child])
                                            </a>
                                        @else
                                            <span>@include('layouts.partials.menu-label', ['item' => $child])</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach

                    @if ($flatFooterItems->isNotEmpty())
                        <div class="footer-col">
                            <div class="footer-col-title"><span>دسترسی سریع</span></div>
                            <ul class="footer-col-list">
                                @foreach ($flatFooterItems as $item)
                                    <li>
                                        @if ($item->type === 'url' && $item->url)
                                            <a href="{{ $item->href }}"
                                               @class(['active' => $item->isCurrent()])
                                               @if ($item->target === '_blank') target="_blank" rel="noopener" @endif
                                               @unless ($item->title) aria-label="{{ $item->label }}" @endunless>
                                                @include('layouts.partials.menu-label', ['item' => $item])
                                            </a>
                                        @else
                                            <span>@include('layouts.partials.menu-label', ['item' => $item])</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </nav>
            @else
                <ul class="footer-links">
                    @forelse ($footerMenu as $item)
                        <li>
                            @if ($item->type === 'url' && $item->url)
                                <a href="{{ $item->href }}"
                                   @class(['active' => $item->isCurrent()])
                                   @if ($item->target === '_blank') target="_blank" rel="noopener" @endif
                                   @unless ($item->title) aria-label="{{ $item->label }}" @endunless>
                                    @include('layouts.partials.menu-label', ['item' => $item])
                                </a>
                            @else
                                <span>@include('layouts.partials.menu-label', ['item' => $item])</span>
                            @endif
                        </li>
                    @empty
                        {{-- تا وقتی منوی فوتر در پنل خالی است، لینک‌های پیش‌فرض نمایش داده می‌شود --}}
                        @foreach (\App\Models\Post::artworkTypes() as $key => $type)
                            <li><a href="{{ \App\Models\Post::artworkUrl($key) }}">{{ $type['label'] }}</a></li>
                        @endforeach
                        <li><a href="{{ route('site.articles') }}">نوشته‌ها</a></li>
                        <li><a href="{{ route('site.artists') }}">هنرمندان</a></li>
                        <li><a href="{{ route('site.invitations') }}">فراخوان‌ها</a></li>
                    @endforelse
                </ul>
                <div class="footer-social">
                    @include('site.partials.social-links')
                </div>
            @endif
        </div>
        @php($copyrightText = \App\Models\Setting::copyrightText())
        @if ($copyrightText !== '')
            <div class="footer-bottom">
                <div class="container">
                    {!! nl2br(e($copyrightText)) !!}
                </div>
            </div>
        @endif
    </footer>
@endunless

@if ($menuHasIcons)
    {{-- آیکن‌های منو (Feather). مسیر فایل را در صورت لزوم با مسیر واقعی در پروژه‌ات عوض کن --}}
    <script src="{{ asset('assets/admin/vendors/feather-icons/feather.min.js') }}"></script>
    <script>window.feather && feather.replace({width: 20, height: 20});</script>
@endif

<script src="{{ asset('assets/front/js/site.js') }}?v={{ filemtime(public_path('assets/front/js/site.js')) }}"
        defer></script>
@stack('scripts')
</body>
</html>
