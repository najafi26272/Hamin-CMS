@extends('layouts.site')

@section('title', 'هنرمندان')

@section('content')
<div class="container page">
    <div class="page-head">
        <div>
            <h1>خانواده هامین</h1>
            <p>هنرمندان عضو مجمع هنری هامین</p>
        </div>
    </div>

    @if ($artists->isEmpty())
        <div class="empty">
            <x-site.icon name="users" />
            <div>هنوز هنرمندی معرفی نشده است.</div>
        </div>
    @else
        <div class="grid grid-4" id="artists-list">
            @include('site.partials.artist-items', ['artists' => $artists])
        </div>

        @include('site.partials.load-more', ['paginator' => $artists, 'target' => '#artists-list'])
    @endif
</div>
@endsection
