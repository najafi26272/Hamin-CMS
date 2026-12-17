@php
    $iconStyle = ($item->title ? 'margin-inline-end:.35rem;' : '')
        . ($item->icon_color ? 'color:'.$item->icon_color.';stroke:'.$item->icon_color.';' : '');
@endphp
@if ($item->icon)<i class="icon" data-feather="{{ $item->icon }}" @if ($iconStyle !== '') style="{{ $iconStyle }}" @endif></i>@endif{{ $item->title }}
