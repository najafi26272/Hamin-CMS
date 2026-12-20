@extends('layouts.site')

@section('title', 'صفحه پیدا نشد')

@section('content')
<div class="container">
    <section class="notfound">
        <div class="notfound-code" aria-hidden="true">
            <span>۴</span>
            <span class="notfound-emblem"><img src="{{ \App\Models\Setting::faviconUrl() }}" alt=""></span>
            <span>۴</span>
        </div>

        <h1>صفحه‌ای که دنبالش بودید پیدا نشد</h1>
        <p>ممکن است آدرس اشتباه وارد شده باشد یا این صفحه جابه‌جا یا حذف شده باشد.</p>

        <form action="{{ route('site.posts') }}" method="get" class="notfound-search" role="search">
            <label for="notfound-q" class="sr-only">جستجو</label>
            <input type="search" id="notfound-q" name="q" placeholder="جستجوی اثر، هنرمند و ...">
            <button type="submit" aria-label="جستجو"><x-site.icon name="search" /></button>
        </form>

        <div class="notfound-actions">
            <a href="{{ route('site.home') }}" class="btn btn-primary">بازگشت به خانه</a>
            <a href="{{ route('site.invitations') }}" class="btn btn-outline">فراخوان‌ها</a>
        </div>


    </section>
</div>
@endsection
