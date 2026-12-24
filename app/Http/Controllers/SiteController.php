<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Event;
use App\Models\Page;
use App\Models\PageElement;
use App\Models\PageView;
use App\Models\Post;
use App\Models\PostType;
use App\Models\SelectedArtist;
use App\Models\Slider;
use App\Models\Tag;
use App\Models\User;
use App\PageBuilder\Contracts\LoadMoreElement;
use App\PageBuilder\PageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// صفحه‌های سایت عمومی (فقط محتوای منتشرشده نمایش داده می‌شود)
class SiteController extends Controller
{
    public function home()
    {
        $homepage = Page::homepage()->first();
        if ($homepage) {
            return $this->renderPage($homepage);
        }

        $latest = fn (string $type, int $count) => Post::published()->where('type', $type)
            ->with('user')
            ->latest('published_at')->take($count)->get();

        return view('site.home', [
            'sliders' => Slider::active()->get(),
            // تعداد آثار منتشرشده هر قالب برای باکس‌های زیر اسلایدر
            'typeCounts' => Post::published()->whereIn('type', ['visual', 'audio', 'video', 'poem'])
                ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'visuals' => $latest('visual', 4),
            'audios' => $latest('audio', 2),
            'videos' => $latest('video', 2),
            'poems' => $latest('poem', 4),
            'articles' => Post::published()
                ->articles()
                ->whereRelation('categories', 'slug', 'blog')
                ->with('categories')
                ->latest('published_at')
                ->take(4)
                ->get(),
            'artists' => SelectedArtist::orderBy('order')->with('user')->get(),
        ]);
    }

    public function contentByType(Request $request, string $slug)
    {
        $type = PostType::keyBySlug($slug);
        abort_unless($type, 404);

        return redirect()->to(Post::artworkUrl($type).($request->filled('page') ? '?page='.(int) $request->query('page') : ''), 301);
    }

    // آرشیو آثار هنری (با فیلتر قالب آثار، برچسب و جستجو)
    public function posts(Request $request)
    {
        if ($request->filled('category')) {
            return redirect()->to(Category::urlFor((string) $request->query('category')), 301);
        }

        if ($request->query('type') === 'article') {
            return redirect()->route('site.articles', array_filter([
                'page' => $request->query('page'),
            ]));
        }

        $type = in_array($request->query('type'), Post::ARTWORK_TYPES, true) ? $request->query('type') : null;

        if ($type && ! $request->ajax() && ! $request->filled('q') && ! $request->filled('tag')) {
            return redirect()->to(Post::artworkUrl($type).($request->filled('page') ? '?page='.(int) $request->query('page') : ''), 301);
        }

        return $this->renderPostsArchive($request, $type);
    }

    private function renderPostsArchive(Request $request, ?string $type)
    {
        $tag = $request->filled('tag') ? Tag::where('slug', $request->query('tag'))->first() : null;
        $q = trim((string) $request->query('q'));

        $posts = Post::published()
            ->with(['categories', 'user'])
            ->when(! $tag && $q === '', fn ($query) => $query->artworks())
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($tag, fn ($query) => $query->whereHas('tags', fn ($t) => $t->whereKey($tag->id)))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('creator_name', 'like', $like)->orWhere('content', 'like', $like));
            })
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.post-items', [
                    'posts' => $posts,
                    'type' => $type,
                    'showType' => ! $type,
                ])->render(),
                'next_url' => $posts->nextPageUrl(),
            ]);
        }

        $title = match (true) {
            $q !== '' => 'نتایج جستجو برای «'.$q.'»',
            (bool) $tag => 'برچسب: '.$tag->name,
            (bool) $type => Post::TYPES[$type]['label'],
            default => 'آثار هنری',
        };

        $like = '%'.addcslashes($q, '%_\\').'%';
        $artists = $q !== ''
            ? User::where('artist_status', 'approved')
                ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like))
                ->take(6)->get()
            : collect();

        return view('site.posts', compact('posts', 'type', 'tag', 'q', 'title', 'artists'));
    }

    public function articles(Request $request)
    {
        if ($request->filled('category')) {
            return redirect()->to(Category::urlFor((string) $request->query('category')), 301);
        }

        $posts = Post::published()
            ->with(['categories', 'user'])
            ->articles()
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.post-items', [
                    'posts' => $posts,
                    'type' => 'article',
                    'showType' => false,
                ])->render(),
                'next_url' => $posts->nextPageUrl(),
            ]);
        }

        $category = null;
        $title = 'نوشته‌ها';

        return view('site.articles', compact('posts', 'category', 'title'));
    }

    public function category(Request $request, Category $category)
    {
        $display = $category->displaySettings();

        $posts = Post::published()
            ->with(['categories', 'user'])
            ->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $category->selfAndDescendantIds()))
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.post-items', [
                    'posts' => $posts,
                    'type' => 'article',
                    'showType' => false,
                    'display' => $display,
                ])->render(),
                'next_url' => $posts->nextPageUrl(),
            ]);
        }

        $title = $category->name;

        return view('site.articles', compact('posts', 'category', 'title', 'display'));
    }

    public function legacyPost(Post $post)
    {
        abort_unless($post->status === 'published' && $post->published_at?->isPast(), 404);

        return redirect()->to($post->url, 301);
    }

    public function post(string $section, Post $post)
    {
        abort_unless($post->status === 'published' && $post->published_at?->isPast(), 404);

        $decodedSection = rawurldecode($section);
        $post->load('categories');

        if ($post->isArtwork()) {
            $canonical = PostType::slugFor($post->type);
            if ($decodedSection !== $canonical) {
                return redirect()->to($post->url, 301);
            }
        } else {
            $validSlugs = $post->categories->pluck('slug')->all();
            if (empty($validSlugs)) {
                $validSlugs = ['blog'];
            }
            if (! in_array($decodedSection, $validSlugs, true)) {
                return redirect()->to($post->url, 301);
            }
        }

        $this->recordView($post);

        $post->load([
            'user.artSpecialties',
            'tags',
            'images',
            'coArtists' => fn ($q) => $q
                ->where('artist_status', 'approved')
                ->with('artSpecialties')
                ->orderBy('post_co_artists.id'),
        ]);
        $comments = $post->comments()
            ->whereNull('parent_id')->where('status', 'approved')
            ->with(['replies' => fn ($q) => $q->where('status', 'approved')->oldest()])
            ->oldest()->get();

        $related = Post::published()->with('categories')->where('type', $post->type)->whereKeyNot($post->id)
            ->latest('published_at')->take(4)->get();

        $media = $this->mediaInfo($post);

        // تصویر کاور: پوستر مطلب، یا خود تصویر اصلی در لوح
        $cover = $post->image_url ?? ($post->type === 'visual' ? $media['url'] ?? null : null);

        // متن صوتی‌ها می‌تواند توضیحات یا متن شعر باشد؛ چند سطر کوتاه یعنی شعر
        $looksLikePoem = $this->looksLikePoem($post->content);
        $user = auth()->user();
        $isLiked = $post->isArtwork() && $post->isLikedBy($user);
        $isBookmarked = $post->isArtwork() && $post->isBookmarkedBy($user);

        return view('site.post', compact('post', 'comments', 'related', 'media', 'cover', 'looksLikePoem', 'isLiked', 'isBookmarked'));
    }

    // اطلاعات فایل اصلی مطلب؛ null اگر فایلی ثبت نشده یا روی دیسک وجود ندارد
    private function mediaInfo(Post $post): ?array
    {
        $disk = Storage::disk('public');

        if (! $post->media_file || ! $disk->exists($post->media_file)) {
            return null;
        }

        $bytes = $disk->size($post->media_file);
        $size = match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 1).' مگابایت',
            $bytes >= 1024 => round($bytes / 1024).' کیلوبایت',
            default => $bytes.' بایت',
        };

        $dimensions = null;
        if ($post->type === 'visual' && ($info = @getimagesize($disk->path($post->media_file)))) {
            $dimensions = $info[0].' × '.$info[1].' پیکسل';
        }

        return [
            'url' => $post->media_url,
            'format' => strtoupper(pathinfo($post->media_file, PATHINFO_EXTENSION)),
            'size' => $size,
            'dimensions' => $dimensions,
        ];
    }

    private function looksLikePoem(?string $html): bool
    {
        preg_match_all('#<p[^>]*>(.*?)</p>#su', (string) $html, $m);
        $lines = array_filter(array_map(fn ($l) => trim(strip_tags($l)), $m[1]));

        return count($lines) >= 4 && collect($lines)->every(fn ($l) => mb_strlen($l) <= 90);
    }

    public function storeComment(Request $request, Post $post)
    {
        abort_unless($post->status === 'published' && $post->published_at?->isPast(), 404);

        // فیلد مخفی برای ربات‌ها
        if ($request->filled('website')) {
            return back();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'contact' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'body.min' => 'متن دیدگاه خیلی کوتاه است.',
        ], ['name' => 'نام', 'contact' => 'ایمیل یا شماره تماس', 'body' => 'متن دیدگاه']);

        $post->comments()->create($data + [
            'status' => 'pending',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return redirect()->to($post->url.'#comments')
            ->with('success', 'دیدگاه شما ثبت شد و پس از تأیید نمایش داده می‌شود.');
    }

    public function artists(Request $request)
    {
        $artists = User::where('artist_status', 'approved')
            ->with('artSpecialties')
            ->withCount([
                'posts' => fn ($q) => $q->published()->artworks(),
                'coPosts' => fn ($q) => $q->published()->artworks(),
            ])
            ->orderByRaw('(posts_count + co_posts_count) desc')
            ->orderBy('first_name')
            ->paginate(16)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.artist-items', compact('artists'))->render(),
                'next_url' => $artists->nextPageUrl(),
            ]);
        }

        return view('site.artists', compact('artists'));
    }

    public function artist(Request $request, string $username)
    {
        $artist = User::where('username', $username)
            ->where('artist_status', 'approved')
            ->with('artSpecialties')->with('state')->with('residenceCity')
            ->firstOrFail();

        $posts = Post::published()
            ->artworks()
            ->with(['categories', 'user'])
            ->forArtist($artist->id)
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.post-items', [
                    'posts' => $posts,
                    'type' => null,
                    'showType' => true,
                ])->render(),
                'next_url' => $posts->nextPageUrl(),
            ]);
        }

        return view('site.artist', compact('artist', 'posts'));
    }

    public function events(Request $request)
    {
        $now = now();

        $events = Event::where('is_active', true)
            ->orderByRaw('CASE WHEN ends_at >= ? THEN 0 ELSE 1 END', [$now])
            ->orderByRaw('CASE WHEN ends_at >= ? THEN starts_at END ASC', [$now])
            ->orderByRaw('CASE WHEN ends_at < ? THEN starts_at END DESC', [$now])
            ->paginate(12)
            ->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('site.partials.event-items', compact('events'))->render(),
                'next_url' => $events->nextPageUrl(),
            ]);
        }

        return view('site.events', compact('events'));
    }

    public function event(Event $event)
    {
        abort_unless($event->is_active, 404);

        $others = Event::upcoming()->whereKeyNot($event->id)->take(4)->get();

        return view('site.event', compact('event', 'others')); // اگر نام ویوی تکی site.event است
    }

    public function page(Request $request, string $page)
    {
        $decoded = rawurldecode($page);
        $type = PostType::keyBySlug($decoded);

        if ($type) {
            $canonical = PostType::slugFor($type);
            if ($decoded !== $canonical && ! $request->ajax()) {
                return redirect()->to(Post::artworkUrl($type).($request->filled('page') ? '?page='.(int) $request->query('page') : ''), 301);
            }

            return $this->renderPostsArchive($request, $type);
        }

        $category = Category::where('slug', $decoded)->first();
        if ($category) {
            return $this->category($request, $category);
        }

        $pageModel = Page::where('slug', $decoded)->firstOrFail();
        $isPreview = false;

        if (! $pageModel->is_active) {
            $canPreview = $request->boolean('preview')
                && auth()->check()
                && Gate::allows('manage-pages');
            abort_unless($canPreview, 404);
            $isPreview = true;
        }

        return $this->renderPage($pageModel, $isPreview);
    }

    public function previewPage(Page $page)
    {
        return $this->renderPage($page, true);
    }

    public function pageBuilderElementItems(Request $request, PageElement $element)
    {
        $element->load('block.section.page');
        $block = $element->block;
        $section = $block?->section;
        $pageModel = $section?->page;

        abort_unless(
            $pageModel
            && $pageModel->usesBuilder()
            && $section->is_active
            && $block->is_active
            && $element->is_active,
            404
        );

        $isPreview = false;
        if (! $pageModel->is_active) {
            $canPreview = $request->boolean('preview')
                && auth()->check()
                && Gate::allows('manage-pages');
            abort_unless($canPreview, 404);
            $isPreview = true;
        }

        $definition = $element->definition();
        abort_unless($definition instanceof LoadMoreElement, 404);

        $pageNum = max(1, (int) $request->query('page', 2));
        $result = $definition->renderLoadMorePage($element, $pageNum);
        abort_unless($result !== null, 404);

        $nextUrl = $result['has_more'] && $result['next_page'] !== null
            ? route('site.page-builder.element.items', array_filter([
                'element' => $element->id,
                'page' => $result['next_page'],
                'preview' => $isPreview ? 1 : null,
            ]))
            : null;

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'html' => $result['html'],
                'next_url' => $nextUrl,
            ]);
        }

        $redirectUrl = $isPreview
            ? route('pages.preview', ['page' => $pageModel])
            : ($pageModel->is_homepage ? route('site.home') : $pageModel->url);

        return redirect()->to($redirectUrl);
    }

    private function renderPage(Page $pageModel, bool $isPreview = false)
    {
        $builderSections = [];
        if ($pageModel->usesBuilder()) {
            $pageModel->load('activeSections.activeBlocks.activeElements');
            $builderSections = app(PageRenderer::class)->resolveSections($pageModel);
        }

        $response = response()->view('site.page', [
            'page' => $pageModel,
            'builderSections' => $builderSections,
            'isPreview' => $isPreview,
        ]);

        if ($isPreview) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    // ثبت بازدید: هر مطلب در هر نشست فقط یک بار شمرده می‌شود
    private function recordView(Post $post): void
    {
        $key = 'viewed_posts';
        $viewed = session($key, []);

        if (in_array($post->id, $viewed, true)) {
            return;
        }

        session()->put($key, array_slice([...$viewed, $post->id], -200));

        $request = request();

        PageView::create([
            'viewable_type' => $post->getMorphClass(),
            'viewable_id' => $post->id,
            'url' => mb_substr($request->fullUrl(), 0, 2048),
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
            'referer' => $request->headers->get('referer') ? mb_substr($request->headers->get('referer'), 0, 2048) : null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'user_id' => auth()->id(),
            'viewed_at' => now(),
        ]);

        // بدون تغییر updated_at مطلب
        DB::table('posts')->where('id', $post->id)->increment('views_count');
    }
}
