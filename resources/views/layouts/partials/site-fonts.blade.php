@php($siteFontsCss = app(\App\Services\SiteFontService::class)->css())
@if ($siteFontsCss !== '')
    <style id="site-fonts">{!! $siteFontsCss !!}</style>
@endif
