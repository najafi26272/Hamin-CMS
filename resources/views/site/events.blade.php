@extends('layouts.site')

@section('title', 'قرارها')

@section('content')
    <div class="container page">
        <div class="page-head">
            <div>
                <h1>قرارها</h1>
            </div>
        </div>

        @if ($events->isEmpty())
            <div class="empty">
                <x-site.icon name="calendar"/>
                <div>در حال حاضر فراخوانی ثبت نشده است.</div>
            </div>
        @else
            <div class="event-list" id="events-list">
                @include('site.partials.event-items', ['events' => $events])
            </div>

            @include('site.partials.load-more', ['paginator' => $events, 'target' => '#events-list'])
        @endif
    </div>



@endsection
