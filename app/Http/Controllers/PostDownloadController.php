<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PostDownloadController extends Controller
{
    public function __invoke(Request $request, Post $post)
    {
        abort_unless($post->type === 'visual' && $post->status === 'published' && $post->published_at?->isPast(), 404);

        // مهمان به صفحه مطلب برمی‌گردد و پنجره ورود باز می‌شود
        if (! auth()->check()) {
            return redirect($post->url.'?login=1');
        }

        if ($post->hasMainFile()) {
            if ($this->isFirstChunk($request)) {
                $this->record($request, $post, 'file');
            }

            return $this->fileResponse($post, $this->downloadName($post));
        }

        if ($post->file_link) {
            $this->record($request, $post, 'link');

            return redirect()->away($post->file_link);
        }

        abort(404);
    }

    // دانلود فایل از داخل پنل (برای بررسی)، بدون ثبت در آمار
    public function admin(Post $post)
    {
        abort_unless($post->hasMainFile(), 404);

        return $this->fileResponse($post, $post->main_file_name ?: $this->downloadName($post));
    }

    private function fileResponse(Post $post, string $name)
    {
        $response = response()->download(Storage::disk(Post::MAIN_FILE_DISK)->path($post->main_file), $name);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function downloadName(Post $post): string
    {
        $extension = pathinfo($post->main_file, PATHINFO_EXTENSION);

        return str_replace(['/', '\\'], '-', $post->title).($extension ? '.'.$extension : '');
    }

    // دانلود منیجرها فایل را تکه‌تکه می‌گیرند؛ فقط تکه اول شمرده می‌شود
    private function isFirstChunk(Request $request): bool
    {
        $range = $request->header('Range');

        return ! $range || preg_match('/^bytes=0-/i', trim($range));
    }

    private function record(Request $request, Post $post, string $source): void
    {
        DB::transaction(function () use ($request, $post, $source) {
            PostDownload::create([
                'post_id' => $post->id,
                'user_id' => auth()->id(),
                'source' => $source,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
                'downloaded_at' => now(),
            ]);

            // updated_at مطلب نباید عوض شود
            DB::table('posts')->where('id', $post->id)->increment('downloads_count');
        });
    }
}
