@foreach ($events as $event)
    @include('site.partials.event-card', ['listView' => true])
@endforeach
