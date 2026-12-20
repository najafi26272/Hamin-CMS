@foreach ($items as $item)
    @if ($item->children->isNotEmpty())
        <li @class(['has-dropdown', 'has-link' => $item->type === 'url' && $item->url])>
            @if ($item->type === 'url' && $item->url)
                <div class="nav-split">
                    <a href="{{ $item->href }}"
                       @class(['active' => $item->isCurrent()])
                       @if ($item->target === '_blank') target="_blank" rel="noopener" @endif
                       @unless ($item->title) aria-label="{{ $item->label }}" @endunless>
                        @include('layouts.partials.menu-label', ['item' => $item])
                    </a>
                    <button type="button" class="dropdown-toggle" aria-expanded="false" aria-label="باز کردن زیرمنو">
                        <x-site.icon name="chevron-down" class="chevron"/>
                    </button>
                </div>
            @else
                <button type="button" class="dropdown-toggle" aria-expanded="false">
                    @include('layouts.partials.menu-label', ['item' => $item])
                    <x-site.icon name="chevron-down" class="chevron"/>
                </button>
            @endif
            <ul class="dropdown">
                @foreach ($item->children as $child)
                    <li>
                        <a href="{{ $child->href }}"
                           @class(['active' => $child->isCurrent()])
                           @if ($child->target === '_blank') target="_blank" rel="noopener" @endif
                           @unless ($child->title) aria-label="{{ $child->label }}" @endunless>
                            @include('layouts.partials.menu-label', ['item' => $child])
                        </a>
                    </li>
                @endforeach
            </ul>
        </li>
    @else
        <li>
            <a href="{{ $item->href }}"
               @class(['active' => $item->isCurrent()])
               @if ($item->target === '_blank') target="_blank" rel="noopener" @endif
               @unless ($item->title) aria-label="{{ $item->label }}" @endunless>
                @include('layouts.partials.menu-label', ['item' => $item])
            </a>
        </li>
    @endif
@endforeach
