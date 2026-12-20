@if ($paginator->hasMorePages())
    <div class="load-more-wrap">
        <a href="{{ $paginator->nextPageUrl() }}"
           class="btn btn-outline load-more-btn"
           data-load-more
           data-target="{{ $target }}">
            نمایش بیشتر
        </a>
    </div>
@endif
