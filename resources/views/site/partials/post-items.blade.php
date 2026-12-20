@if (($type ?? null) === 'audio')
    @foreach ($posts as $post)
        @include('site.partials.audio-card-home')
    @endforeach
@else
    @foreach ($posts as $post)
        @include('site.partials.post-card', ['showType' => $showType ?? false, 'display' => $display ?? null])
    @endforeach
@endif
