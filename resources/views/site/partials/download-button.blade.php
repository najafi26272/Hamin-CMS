<a href="{{ route('site.post.download', $post) }}"
   id="download-btn"
   data-auth="{{ auth()->check() ? '1' : '0' }}"
   class="btn btn-primary">
    <svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.5"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 3v13M7.5 11.5 12 16.5l4.5-5M3 15v2a4 4 0 0 0 4 4h10a4 4 0 0 0 4-4v-2"/>
    </svg>
    دریافت فایل اصلی
    @if ($post->main_file && $post->main_file_size_label)
        ({{ $post->main_file_size_label }})
    @endif
</a>
