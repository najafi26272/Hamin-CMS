<?php

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostType;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component {
    private const GATE = 'manage-menus';

    public const LINK_SOURCES = [
        'category' => 'نوشته‌ها و دسته‌بندی',
        'artwork' => 'آثار هنری',
        'post' => 'جزئیات نوشته / اثر هنری',
        'page' => 'برگه‌ها',
        'tag' => 'برچسب‌ها',
        'custom' => 'لینک دلخواه',
    ];

    public string $location = 'main';

    public bool $showForm = false;
    public ?int $editingId = null;

    public string $title = '';
    public string $type = 'url';
    public string $linkSource = 'custom';
    public string $selectedTarget = '';
    public string $autoTitle = '';
    public string $url = '';
    public string $icon = '';
    public string $icon_color = '';
    public string $parent_id = '';
    public bool $new_tab = false;
    public bool $is_active = true;

    public function mount(): void
    {
        abort_unless(Gate::allows(self::GATE), 403);
    }

    /* ---------------- داده‌ها ---------------- */

    #[Computed]
    public function tree()
    {
        return MenuItem::where('location', $this->location)
            ->whereNull('parent_id')
            ->orderBy('sort_order')->orderBy('id')
            ->with('children')
            ->get();
    }

    #[Computed]
    public function rootOptions()
    {
        return MenuItem::where('location', $this->location)
            ->whereNull('parent_id')
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'title', 'icon']);
    }

    #[Computed]
    public function counts()
    {
        return MenuItem::selectRaw('location, count(*) as total')->groupBy('location')->pluck('total', 'location');
    }

    #[Computed]
    public function editingHasChildren(): bool
    {
        return $this->editingId && MenuItem::where('parent_id', $this->editingId)->exists();
    }

    #[Computed]
    public function categoryTargets(): array
    {
        $slugs = Category::pluck('slug', 'id');

        $items = [
            ['value' => '__all__', 'label' => 'همه نوشته‌های سایت', 'title' => 'نوشته‌ها'],
        ];

        foreach (Category::treeOptions() as $opt) {
            $slug = $slugs[$opt['id']] ?? '';
            if ($slug !== '') {
                $items[] = [
                    'value' => $slug,
                    'label' => $opt['name'],
                    'title' => ltrim($opt['name'], '— '),
                ];
            }
        }

        return $items;
    }

    #[Computed]
    public function artworkTargets(): array
    {
        $items = [
            ['value' => 'all', 'label' => 'همه آثار هنری', 'title' => 'آثار هنری'],
        ];

        foreach (Post::artworkTypes() as $key => $cfg) {
            $items[] = ['value' => $key, 'label' => $cfg['label'], 'title' => $cfg['label']];
        }

        return $items;
    }

    #[Computed]
    public function pageTargets(): array
    {
        $items = [
            ['value' => '__invitations__', 'label' => 'فراخوان‌ها', 'title' => 'فراخوان‌ها'],
        ];

        foreach (Page::orderBy('title')->get(['slug', 'title', 'is_active']) as $page) {
            $items[] = [
                'value' => $page->slug,
                'label' => $page->title.($page->is_active ? '' : ' (غیرفعال)'),
                'title' => $page->title,
            ];
        }

        return $items;
    }

    #[Computed]
    public function tagTargets(): array
    {
        return Tag::orderBy('name')->get(['slug', 'name'])
            ->map(fn ($tag) => [
                'value' => $tag->slug,
                'label' => $tag->name,
                'title' => $tag->name,
            ])
            ->all();
    }

    #[Computed]
    public function postTargets(): array
    {
        return Post::published()
            ->with('categories')
            ->latest('published_at')
            ->limit(200)
            ->get(['id', 'type', 'title', 'slug'])
            ->map(function (Post $post) {
                $prefix = $post->isArtwork()
                    ? ($post->typeConfig()['singular'] ?? 'اثر')
                    : ($post->categories->first()?->name ?? 'نوشته');

                return [
                    'value' => $post->slug,
                    'label' => '['.$prefix.'] '.$post->title,
                    'title' => $post->title,
                ];
            })
            ->all();
    }

    #[Computed]
    public function currentTargets(): array
    {
        return match ($this->linkSource) {
            'category' => $this->categoryTargets,
            'artwork' => $this->artworkTargets,
            'post' => $this->postTargets,
            'page' => $this->pageTargets,
            'tag' => $this->tagTargets,
            default => [],
        };
    }

    public function updatedLinkSource(): void
    {
        $this->selectedTarget = '';

        if ($this->linkSource !== 'custom') {
            $this->url = '';
        }

        $this->resetValidation(['url', 'selectedTarget']);
    }

    public function updatedSelectedTarget(): void
    {
        if ($this->linkSource === 'custom') {
            return;
        }

        $this->url = $this->resolveTargetUrl($this->linkSource, $this->selectedTarget);

        // اگر عنوان خالی است یا خودکار پر شده بود، با نام گزینه انتخابی به‌روز می‌شود
        $match = collect($this->currentTargets)->firstWhere('value', $this->selectedTarget);
        if ($match && ($this->title === '' || $this->title === $this->autoTitle)) {
            $this->title = $match['title'];
            $this->autoTitle = $match['title'];
        }

        $this->resetValidation(['url', 'selectedTarget']);
    }

    private function resolveTargetUrl(string $source, string $value): string
    {
        if ($value === '') {
            return '';
        }

        return match ($source) {
            'category' => $value === '__all__'
                ? route('site.articles', [], false)
                : '/'.$value,
            'tag' => route('site.posts', ['tag' => $value], false),
            'page' => $value === '__invitations__'
                ? route('site.invitations', [], false)
                : '/'.$value,
            'artwork' => $value === 'all'
                ? route('site.content.index', [], false)
                : '/'.PostType::slugFor($value),
            'post' => ($post = Post::with('categories')->where('slug', $value)->first())
                ? $post->relativeUrl()
                : '',
            default => '',
        };
    }

    private function detectLinkSource(?string $url): array
    {
        if (! $url) {
            return ['custom', ''];
        }

        $parts = parse_url($url) ?: [];
        if (! empty($parts['host'])) {
            return ['custom', ''];
        }

        $path = trim(rawurldecode($parts['path'] ?? ''), '/');
        parse_str($parts['query'] ?? '', $query);

        if ($path === 'invitations') {
            return ['page', '__invitations__'];
        }

        if ($path === 'articles') {
            if (! empty($query['category']) && collect($this->categoryTargets)->contains('value', $query['category'])) {
                return ['category', (string) $query['category']];
            }
            if (empty($query)) {
                return ['category', '__all__'];
            }
        }

        if (str_starts_with($path, 'page/')) {
            $slug = substr($path, 5);
            if (collect($this->pageTargets)->contains('value', $slug)) {
                return ['page', $slug];
            }
        }

        if ($path !== '' && ! str_contains($path, '/')) {
            $typeKey = PostType::keyBySlug($path);
            if ($typeKey) {
                return ['artwork', $typeKey];
            }
            if ($path !== '__all__' && collect($this->categoryTargets)->contains('value', $path)) {
                return ['category', $path];
            }
            if ($path !== '__invitations__' && collect($this->pageTargets)->contains('value', $path)) {
                return ['page', $path];
            }
        }

        if ($path === 'content') {
            return ['artwork', 'all'];
        }

        if (str_starts_with($path, 'content/')) {
            $typeKey = PostType::keyBySlug(substr($path, 8));
            if ($typeKey) {
                return ['artwork', $typeKey];
            }
        }

        if (str_starts_with($path, 'category/')) {
            $slug = substr($path, 9);
            if (collect($this->categoryTargets)->contains('value', $slug)) {
                return ['category', $slug];
            }
        }

        if (str_starts_with($path, 'post/')) {
            $slug = substr($path, 5);
            if ($slug !== '' && collect($this->postTargets)->contains('value', $slug)) {
                return ['post', $slug];
            }
        }

        if (substr_count($path, '/') === 1) {
            [$first, $second] = explode('/', $path, 2);
            if (! in_array($first, ['page', 'content', 'category', 'artists', 'invitations', 'panel'], true)
                && $second !== ''
                && collect($this->postTargets)->contains('value', $second)) {
                return ['post', $second];
            }
        }

        if ($path === 'blog' || $path === 'articles') {
            if (! empty($query['category']) && collect($this->categoryTargets)->contains('value', $query['category'])) {
                return ['category', (string) $query['category']];
            }
            if (empty($query)) {
                return ['category', '__all__'];
            }
        }

        if ($path === 'posts') {
            if (! empty($query['category']) && collect($this->categoryTargets)->contains('value', $query['category'])) {
                return ['category', (string) $query['category']];
            }
            if (! empty($query['tag']) && collect($this->tagTargets)->contains('value', $query['tag'])) {
                return ['tag', (string) $query['tag']];
            }
            if (! empty($query['type']) && collect($this->artworkTargets)->contains('value', $query['type'])) {
                return ['artwork', (string) $query['type']];
            }
            if (empty($query)) {
                return ['artwork', 'all'];
            }
        }

        return ['custom', ''];
    }

    /* ---------------- اعتبارسنجی ---------------- */

    protected function rules(): array
    {
        return [
            // عنوان و آیکن: حداقل یکی از این دو لازم است
            'title' => ['required_without:icon', 'nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(MenuItem::TYPES))],
            'url' => [
                Rule::requiredIf(fn () => $this->type === 'url'),
                'nullable', 'max:2048',
                'regex:/^(https?:\/\/|\/|#|mailto:|tel:)\S*$/i',
            ],
            'icon' => ['required_without:title', 'nullable', 'max:50', 'regex:/^[a-z0-9-]+$/'],
            'icon_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'parent_id' => [
                'nullable',
                Rule::exists('menu_items', 'id')->where('location', $this->location)->whereNull('parent_id'),
            ],
            'new_tab' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'title.required_without' => 'عنوان یا آیکن را وارد کنید (حداقل یکی از این دو لازم است).',
            'icon.required_without' => 'آیکن یا عنوان را وارد کنید (حداقل یکی از این دو لازم است).',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'regex' => 'فرمت :attribute صحیح نیست.',
            'in' => ':attribute انتخاب شده معتبر نیست.',
            'exists' => ':attribute انتخاب شده معتبر نیست.',
            'icon_color.regex' => 'رنگ آیکن معتبر نیست.',
            'url.regex' => 'آدرس باید با / یا https:// یا # یا mailto: یا tel: شروع شود. مثلا: /about',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'title' => 'عنوان',
            'type' => 'نوع لینک',
            'url' => 'آدرس',
            'icon' => 'آیکن',
            'icon_color' => 'رنگ آیکن',
            'parent_id' => 'والد',
        ];
    }

    /* ---------------- فرم افزودن / ویرایش ---------------- */

    public function setLocation(string $location): void
    {
        if (! array_key_exists($location, MenuItem::LOCATIONS)) {
            return;
        }

        $this->location = $location;
        $this->closeForm();
        unset($this->tree);
    }

    public function create(?int $parentId = null): void
    {
        if (! $this->guard()) {
            return;
        }

        $this->resetForm();
        $this->parent_id = $parentId ? (string) $parentId : '';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        if (! $this->guard()) {
            return;
        }

        $item = MenuItem::where('location', $this->location)->findOrFail($id);

        $this->resetForm();
        $this->editingId = $item->id;
        $this->title = $item->title ?? '';
        $this->type = $item->type;
        $this->url = $item->url ?? '';
        if ($item->type === 'url') {
            [$this->linkSource, $this->selectedTarget] = $this->detectLinkSource($item->url);
        }
        $this->icon = $item->icon ?? '';
        $this->icon_color = $item->icon_color ?? '';
        $this->parent_id = $item->parent_id ? (string) $item->parent_id : '';
        $this->new_tab = $item->target === '_blank';
        $this->is_active = $item->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(): void
    {
        if (! $this->guard()) {
            return;
        }

        $this->title = trim($this->title);
        if ($this->type === 'url' && $this->linkSource !== 'custom') {
            $this->url = $this->resolveTargetUrl($this->linkSource, $this->selectedTarget);
        } else {
            $this->url = trim($this->url);
        }

        $this->validate();

        $parentId = $this->parent_id === '' ? null : (int) $this->parent_id;

        if ($this->editingId && $parentId !== null) {
            if ($parentId === $this->editingId) {
                $this->addError('parent_id', 'یک آیتم نمی‌تواند زیرمنوی خودش باشد.');
                return;
            }
            if ($this->editingHasChildren) {
                $this->addError('parent_id', 'این آیتم خودش زیرمنو دارد و نمی‌تواند زیرمنوی آیتم دیگری شود.');
                return;
            }
        }

        $data = [
            'location' => $this->location,
            'parent_id' => $parentId,
            'title' => $this->title !== '' ? $this->title : null,
            'type' => $this->type,
            'url' => $this->type === 'url' ? $this->url : null,
            'icon' => $this->icon !== '' ? $this->icon : null,
            'icon_color' => ($this->icon !== '' && $this->icon_color !== '') ? strtolower($this->icon_color) : null,
            'target' => $this->new_tab ? '_blank' : '_self',
            'is_active' => $this->is_active,
        ];

        try {
            if ($this->editingId) {
                $item = MenuItem::where('location', $this->location)->findOrFail($this->editingId);

                // اگر والد عوض شده، آیتم به انتهای گروه جدید می‌رود
                if ($item->parent_id !== $parentId) {
                    $data['sort_order'] = $this->nextOrder($parentId);
                }

                $item->update($data);
                $message = 'آیتم منو با موفقیت ویرایش شد.';
            } else {
                $data['sort_order'] = $this->nextOrder($parentId);
                MenuItem::create($data);
                $message = 'آیتم جدید به منو اضافه شد.';
            }
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره آیتم با خطا مواجه شد. دوباره تلاش کنید.');
            return;
        }

        $this->closeForm();
        unset($this->tree);
        $this->dispatch('notify', type: 'success', message: $message);
    }

    /* ---------------- عملیات روی درخت ---------------- */

    /**
     * ذخیره ترتیب و ساختار بعد از کشیدن و رها کردن.
     * ورودی: [ ['id' => 1, 'children' => [4, 5]], ['id' => 2, 'children' => []], ... ]
     */
    public function saveOrder(array $tree): void
    {
        if (! $this->guard()) {
            return;
        }

        $valid = MenuItem::where('location', $this->location)->pluck('id')->all();
        $seen = [];
        $roots = [];

        foreach ($tree as $node) {
            $id = (int) ($node['id'] ?? 0);
            if (! in_array($id, $valid, true) || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            $children = [];
            foreach ((array) ($node['children'] ?? []) as $childId) {
                $childId = (int) $childId;
                if (! in_array($childId, $valid, true) || isset($seen[$childId])) {
                    continue;
                }
                $seen[$childId] = true;
                $children[] = $childId;
            }

            $roots[] = ['id' => $id, 'children' => $children];
        }

        DB::transaction(function () use ($roots) {
            foreach ($roots as $i => $root) {
                MenuItem::whereKey($root['id'])->update(['parent_id' => null, 'sort_order' => $i + 1]);

                foreach ($root['children'] as $j => $childId) {
                    MenuItem::whereKey($childId)->update(['parent_id' => $root['id'], 'sort_order' => $j + 1]);
                }
            }

            // محافظ عمق: منو فقط دو سطح دارد. اگر آیتمی زیر یک زیرمنو مانده بود، به سطح اصلی می‌آید.
            $nested = MenuItem::where('location', $this->location)->whereNotNull('parent_id')->pluck('id');
            if ($nested->isNotEmpty()) {
                MenuItem::whereIn('parent_id', $nested)->update(['parent_id' => null]);
            }
        });

        MenuItem::flushCache();
        unset($this->tree);
        $this->dispatch('notify', type: 'success', message: 'ترتیب منو ذخیره شد.');
    }

    public function moveUp(int $id): void
    {
        $this->move($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->move($id, 1);
    }

    public function toggleActive(int $id): void
    {
        if (! $this->guard()) {
            return;
        }

        $item = MenuItem::where('location', $this->location)->findOrFail($id);
        $item->update(['is_active' => ! $item->is_active]);
        unset($this->tree);
    }

    public function delete(int $id): void
    {
        if (! $this->guard()) {
            return;
        }

        // زیرمنوها با cascade همراه والد حذف می‌شوند
        MenuItem::where('location', $this->location)->findOrFail($id)->delete();

        unset($this->tree);
        $this->dispatch('notify', type: 'success', message: 'آیتم از منو حذف شد.');
    }

    /* ---------------- کمکی‌ها ---------------- */

    private function move(int $id, int $direction): void
    {
        if (! $this->guard()) {
            return;
        }

        $item = MenuItem::where('location', $this->location)->findOrFail($id);

        $ids = MenuItem::where('location', $this->location)
            ->where('parent_id', $item->parent_id)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('id')->all();

        $from = array_search($item->id, $ids, true);
        $to = $from === false ? null : $from + $direction;

        if ($to === null || ! isset($ids[$to])) {
            return;
        }

        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

        foreach ($ids as $index => $itemId) {
            MenuItem::whereKey($itemId)->update(['sort_order' => $index + 1]);
        }

        MenuItem::flushCache();
        unset($this->tree);
    }

    private function nextOrder(?int $parentId): int
    {
        return (int) MenuItem::where('location', $this->location)
                ->where('parent_id', $parentId)
                ->max('sort_order') + 1;
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'title', 'type', 'linkSource', 'selectedTarget', 'autoTitle', 'url', 'icon', 'icon_color', 'parent_id', 'new_tab', 'is_active']);
        $this->resetValidation();
    }

    private function guard(): bool
    {
        if (Gate::allows(self::GATE)) {
            return true;
        }

        $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای مدیریت منو را ندارید.');

        return false;
    }
};
?>

<div class="mm-page">
    <style>
        .fi { display: inline-flex; vertical-align: middle; line-height: 1; }
        .btn .fi { margin-inline-end: .3rem; }
        .btn-icon .fi { margin: 0; }

        .mm-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .5rem; }
        .mm-children {
            margin-top: .5rem; margin-inline-start: 2.25rem; padding: .5rem;
            border: 1px dashed var(--bs-border-color); border-radius: .5rem; min-height: 2.75rem;
        }
        .mm-hint { display: none; font-size: .8rem; color: var(--bs-secondary-color); text-align: center; padding: .35rem; }
        .mm-children:not(:has(.mm-node)) .mm-hint { display: block; }

        .mm-row {
            display: flex; align-items: center; gap: .75rem; padding: .6rem .75rem;
            border: 1px solid var(--bs-border-color); border-radius: .5rem; background: var(--bs-body-bg);
        }
        .mm-handle { cursor: grab; color: var(--bs-secondary-color); padding: .25rem; touch-action: none; }
        .mm-handle:active { cursor: grabbing; }
        .mm-icon {
            width: 36px; height: 36px; flex: none; display: grid; place-items: center;
            border-radius: .5rem; background: var(--bs-secondary-bg); color: var(--bs-primary);
        }
        .mm-body { flex: 1; min-width: 0; }
        .mm-title { font-weight: 600; display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
        .mm-meta { font-size: .75rem; color: var(--bs-secondary-color); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mm-actions { display: flex; align-items: center; gap: .25rem; flex-wrap: wrap; justify-content: flex-end; }
        .is-inactive .mm-body, .is-inactive .mm-icon { opacity: .5; }

        .sortable-ghost > .mm-row { border-style: dashed; border-color: var(--bs-primary); background: var(--bs-primary-bg-subtle); }
        .sortable-ghost > .mm-row > * { opacity: .4; }

        .mm-swatch {
            width: 24px; height: 24px; padding: 0; cursor: pointer; border-radius: 50%;
            border: 2px solid var(--bs-body-bg); box-shadow: 0 0 0 1px var(--bs-border-color);
        }
        .mm-swatch.is-selected { box-shadow: 0 0 0 2px var(--bs-primary); }
        .mm-swatch-none { background: linear-gradient(135deg, transparent 44%, var(--bs-danger) 44% 56%, transparent 56%), var(--bs-body-bg); }
        .mm-color-input { width: 32px; height: 28px; padding: 0; border: 0; background: none; cursor: pointer; }

        .mm-backdrop { background: rgba(0, 0, 0, .5); overflow-y: auto; }
        .mm-pick-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(44px, 1fr)); gap: .35rem;
            max-height: 210px; overflow-y: auto; padding: .5rem;
            border: 1px solid var(--bs-border-color); border-radius: .5rem;
        }
        .mm-pick {
            height: 44px; display: grid; place-items: center; cursor: pointer;
            border: 1px solid transparent; border-radius: .5rem; background: transparent; color: var(--bs-body-color);
        }
        .mm-pick:hover { background: var(--bs-secondary-bg); }
        .mm-pick.is-selected { border-color: var(--bs-primary); background: var(--bs-primary-bg-subtle); color: var(--bs-primary); }

        @media (max-width: 767.98px) {
            .mm-row { flex-wrap: wrap; }
            .mm-actions { width: 100%; justify-content: flex-start; }
            .mm-children { margin-inline-start: 1rem; }
        }
    </style>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-1">مدیریت منوی سایت</h5>
            <p class="text-muted small mb-0">
                آیتم‌ها را با دستگیره بکشید تا ترتیبشان عوض شود، و برای ساخت زیرمنو آن را داخل کادر آیتم دیگر رها کنید. تغییرات همان لحظه ذخیره می‌شود.
            </p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="create">
            <span class="fi" data-fi="plus" wire:ignore></span>افزودن آیتم
        </button>
    </div>

    <div class="alert alert-warning d-none mm-no-dnd" wire:ignore>
        کتابخانه کشیدن و رها کردن بارگذاری نشد. فعلا از دکمه‌های بالا و پایین کنار هر آیتم برای تغییر ترتیب استفاده کنید.
    </div>

    <ul class="nav nav-pills mb-3 gap-1">
        @foreach (\App\Models\MenuItem::LOCATIONS as $key => $label)
            <li class="nav-item" wire:key="loc-{{ $key }}">
                <button type="button" class="nav-link {{ $location === $key ? 'active' : '' }}"
                        wire:click="setLocation('{{ $key }}')">
                    {{ $label }}
                    <span class="badge {{ $location === $key ? 'bg-light text-primary' : 'bg-secondary' }} ms-1">
                        {{ $this->counts->get($key, 0) }}
                    </span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-body">
            @if ($this->tree->isEmpty())
                <div class="text-center py-5">
                    <div class="text-muted mb-2"><span class="fi" data-fi="menu" data-size="40" wire:ignore></span></div>
                    <h6 class="mb-1">هنوز آیتمی در این منو نیست</h6>
                    <p class="text-muted small mb-3">اولین آیتم را اضافه کنید، بعد می‌توانید زیرمنو بسازید و ترتیب را بچینید.</p>
                    <button type="button" class="btn btn-primary" wire:click="create">
                        <span class="fi" data-fi="plus" wire:ignore></span>افزودن اولین آیتم
                    </button>
                </div>
            @else
                <ul class="mm-list mm-root">
                    @foreach ($this->tree as $item)
                        <li class="mm-node" data-id="{{ $item->id }}" wire:key="node-{{ $item->id }}">
                            @include('admin.menus._row', ['item' => $item, 'isChild' => false, 'first' => $loop->first, 'last' => $loop->last])

                            <ul class="mm-list mm-children">
                                <li class="mm-hint">زیرمنو را اینجا رها کنید</li>
                                @foreach ($item->children as $child)
                                    <li class="mm-node" data-id="{{ $child->id }}" wire:key="node-{{ $child->id }}">
                                        @include('admin.menus._row', ['item' => $child, 'isChild' => true, 'first' => $loop->first, 'last' => $loop->last])
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>

                <div class="text-muted small mt-3" wire:loading wire:target="saveOrder,moveUp,moveDown,toggleActive,delete">
                    در حال ذخیره...
                </div>
            @endif
        </div>
    </div>

    {{-- فرم افزودن / ویرایش --}}
    @if ($showForm)
        <div class="modal fade show d-block mm-backdrop" tabindex="-1" role="dialog" aria-modal="true"
             wire:key="mm-modal" wire:click.self="closeForm" x-data @keydown.escape.window="$wire.closeForm()">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <form class="modal-content" wire:submit="save" novalidate>
                    <div class="modal-header">
                        <h6 class="modal-title">
                            {{ $editingId ? 'ویرایش آیتم منو' : ($parent_id !== '' ? 'افزودن زیرمنو' : 'افزودن آیتم منو') }}
                            <span class="badge bg-secondary ms-1">{{ \App\Models\MenuItem::LOCATIONS[$location] ?? $location }}</span>
                        </h6>
                        <button type="button" class="btn-close" wire:click="closeForm" aria-label="بستن"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-7 mb-3">
                                <label for="mm_title" class="form-label">عنوان</label>
                                <input type="text" id="mm_title" wire:model="title" autocomplete="off"
                                       class="form-control @error('title') is-invalid @enderror"
                                       placeholder="مثلا: لیست هنرمندان (برای آیتم فقط‌آیکن خالی بگذارید)">
                                <div class="text-muted small mt-1">اگر آیکن انتخاب کنید، عنوان اختیاری است.</div>
                                @error('title') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-md-5 mb-3">
                                <label for="mm_parent" class="form-label">والد</label>
                                <select id="mm_parent" wire:model="parent_id" class="form-select"
                                    @disabled($this->editingHasChildren)>
                                    <option value="">— آیتم اصلی (بدون والد) —</option>
                                    @foreach ($this->rootOptions as $option)
                                        <option value="{{ $option->id }}">{{ $option->label }}</option>
                                    @endforeach
                                </select>
                                @if ($this->editingHasChildren)
                                    <div class="text-muted small mt-1">این آیتم زیرمنو دارد، پس فقط می‌تواند آیتم اصلی باشد.</div>
                                @endif
                                @error('parent_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">نوع لینک</label>
                            <div class="btn-group w-100" role="group">
                                @foreach (\App\Models\MenuItem::TYPES as $key => $label)
                                    <input type="radio" class="btn-check" id="mm_type_{{ $key }}" value="{{ $key }}"
                                           wire:model.live="type" autocomplete="off">
                                    <label class="btn btn-outline-primary" for="mm_type_{{ $key }}">{{ $label }}</label>
                                @endforeach
                            </div>
                        </div>

                        <div class="mb-3">
                            @if ($type === 'url')
                                <label class="form-label">منبع لینک</label>
                                <div class="btn-group w-100 mb-3 flex-wrap" role="group">
                                    @foreach (self::LINK_SOURCES as $sourceKey => $sourceLabel)
                                        <input type="radio" class="btn-check" id="mm_source_{{ $sourceKey }}" value="{{ $sourceKey }}"
                                               wire:model.live="linkSource" autocomplete="off">
                                        <label class="btn btn-outline-secondary btn-sm" for="mm_source_{{ $sourceKey }}">{{ $sourceLabel }}</label>
                                    @endforeach
                                </div>

                                @if ($linkSource === 'custom')
                                    <label for="mm_url" class="form-label">آدرس لینک <span class="text-danger">*</span></label>
                                    <input type="text" id="mm_url" wire:model="url" dir="ltr" autocomplete="off"
                                           class="form-control text-start @error('url') is-invalid @enderror"
                                           placeholder="/artists  یا  https://example.com">
                                    <div class="text-muted small mt-1">مسیر داخلی سایت (مثل /artists) یا آدرس کامل. mailto: و tel: هم قابل استفاده است.</div>
                                    @error('url') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                @else
                                    <label for="mm_target" class="form-label">انتخاب {{ self::LINK_SOURCES[$linkSource] ?? '' }} <span class="text-danger">*</span></label>
                                    <select id="mm_target" wire:model.live="selectedTarget"
                                            class="form-select @error('url') is-invalid @enderror">
                                        <option value="">— انتخاب کنید —</option>
                                        @foreach ($this->currentTargets as $opt)
                                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                                        @endforeach
                                    </select>
                                    @if ($url)
                                        <div class="text-muted small mt-1">
                                            لینک خودکار: <code dir="ltr">{{ $url }}</code>
                                        </div>
                                    @endif
                                    @error('url') <div class="text-danger small mt-1">یک مورد را از لیست انتخاب کنید.</div> @enderror
                                @endif
                            @else
                                <div class="alert alert-light border small mb-0">
                                    این آیتم لینک ندارد و فقط عنوان یا آیکن نمایش می‌دهد. معمولا برای گروه‌بندی زیرمنوها استفاده می‌شود.
                                </div>
                            @endif
                        </div>

                        {{-- انتخاب آیکن --}}
                        <div class="mb-3" wire:ignore
                             x-data="{
                                search: '',
                                names: [],
                                colors: ['#19786f', '#1971c2', '#6741d9', '#c2255c', '#e03131', '#f76707', '#f59f00', '#2f9e44', '#495057'],
                                init() { this.names = window.feather ? Object.keys(feather.icons) : []; },
                                get filtered() {
                                    const s = this.search.trim().toLowerCase();
                                    return s ? this.names.filter(n => n.includes(s)) : this.names;
                                },
                                svg(n) {
                                    return window.feather && feather.icons[n] ? feather.icons[n].toSvg({ width: 20, height: 20 }) : '';
                                },
                             }">
                            <label class="form-label">آیکن <span class="text-muted small">(اگر عنوان ندارید، انتخاب آیکن لازم است)</span></label>

                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="mm-icon" :style="$wire.icon_color ? 'color:' + $wire.icon_color : ''"
                                      x-html="$wire.icon ? svg($wire.icon) : ''"></span>
                                <span class="small text-muted" dir="ltr" x-text="$wire.icon ? $wire.icon : 'بدون آیکن'"></span>
                                <button type="button" class="btn btn-sm btn-link text-danger ms-auto"
                                        x-show="$wire.icon" @click="$wire.icon = ''">حذف آیکن</button>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2" x-show="$wire.icon">
                                <span class="small text-muted">رنگ آیکن:</span>
                                <button type="button" class="mm-swatch mm-swatch-none" title="رنگ پیش‌فرض (بدون رنگ)"
                                        :class="{ 'is-selected': !$wire.icon_color }" @click="$wire.icon_color = ''"></button>
                                <template x-for="c in colors" :key="c">
                                    <button type="button" class="mm-swatch" :title="c" :style="'background:' + c"
                                            :class="{ 'is-selected': $wire.icon_color === c }"
                                            @click="$wire.icon_color = c"></button>
                                </template>
                                <input type="color" class="mm-color-input" title="رنگ دلخواه"
                                       :value="$wire.icon_color || '#000000'" @input="$wire.icon_color = $event.target.value">
                            </div>

                            <input type="search" class="form-control form-control-sm mb-2" dir="ltr" x-model="search"
                                   placeholder="جستجوی آیکن (مثلا home، user، image)">

                            <div class="mm-pick-grid">
                                <template x-for="n in filtered" :key="n">
                                    <button type="button" class="mm-pick" :class="{ 'is-selected': $wire.icon === n }"
                                            :title="n" @click="$wire.icon = n" x-html="svg(n)"></button>
                                </template>
                                <div class="text-muted small p-2" x-show="filtered.length === 0">آیکنی پیدا نشد.</div>
                            </div>
                            @error('icon') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            @error('icon_color') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>

                        <div class="d-flex flex-wrap gap-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="mm_new_tab" wire:model="new_tab">
                                <label class="form-check-label" for="mm_new_tab">باز شدن در تب جدید</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="mm_active" wire:model="is_active">
                                <label class="form-check-label" for="mm_active">فعال (نمایش در سایت)</label>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="closeForm">انصراف</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                            <span wire:loading.remove wire:target="save">{{ $editingId ? 'ذخیره تغییرات' : 'افزودن به منو' }}</span>
                            <span wire:loading wire:target="save">در حال ذخیره...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@script
<script>
    const el = $wire.$el;

    // اول فایل محلی، اگر نبود CDN. برای اطمینان بیشتر فایل Sortable.min.js را در همین مسیر محلی بگذارید.
    const SORTABLE_SOURCES = [
        @js(asset('assets/admin/vendors/sortablejs/Sortable.min.js')),
        'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js',
    ];

    const loadScript = (src) => new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.onload = resolve;
        s.onerror = reject;
        document.head.appendChild(s);
    });

    const ensureSortable = async () => {
        if (window.Sortable) return true;
        for (const src of SORTABLE_SOURCES) {
            try {
                await loadScript(src);
                if (window.Sortable) return true;
            } catch (e) { /* منبع بعدی */ }
        }
        return false;
    };

    // آیکن‌ها: عناصر .fi با wire:ignore پر می‌شوند تا لایووایر آن‌ها را به هم نریزد
    const fillIcons = () => {
        if (!window.feather) return;
        el.querySelectorAll('.fi:not([data-done])').forEach((node) => {
            const size = node.dataset.size || 16;
            const icon = window.feather.icons[node.dataset.fi];
            node.innerHTML = icon ? icon.toSvg({width: size, height: size}) : '';
            node.dataset.done = '1';
        });
    };

    const buildTree = () => {
        const rootList = el.querySelector('.mm-root');
        if (!rootList) return [];

        return [...rootList.querySelectorAll(':scope > .mm-node')].map((li) => ({
            id: Number(li.dataset.id),
            children: [...li.querySelectorAll(':scope > .mm-children > .mm-node')].map((c) => Number(c.dataset.id)),
        }));
    };

    const initLists = () => {
        if (!window.Sortable) return;

        el.querySelectorAll('.mm-list').forEach((list) => {
            if (list._mmSortable) return;

            list._mmSortable = Sortable.create(list, {
                group: {
                    name: 'menu',
                    pull: true,
                    // فقط دو سطح: آیتمی که زیرمنو دارد را نمی‌شود داخل زیرمنو انداخت
                    put: (to, from, dragged) => {
                        if (!to.el.classList.contains('mm-children')) return true;
                        if (dragged.contains(to.el)) return false;
                        return !dragged.querySelector('.mm-node');
                    },
                },
                handle: '.mm-handle',
                draggable: '.mm-node',
                animation: 150,
                fallbackOnBody: true,
                swapThreshold: 0.65,
                emptyInsertThreshold: 16,
                ghostClass: 'sortable-ghost',
                onEnd: (evt) => {
                    if (evt.from === evt.to && evt.oldIndex === evt.newIndex) return;
                    $wire.saveOrder(buildTree());
                },
            });
        });
    };

    let timer;
    new MutationObserver(() => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            fillIcons();
            initLists();
        }, 30);
    }).observe(el, {childList: true, subtree: true});

    (async () => {
        const ok = await ensureSortable();
        fillIcons();
        if (ok) {
            initLists();
        } else {
            el.querySelector('.mm-no-dnd')?.classList.remove('d-none');
        }
    })();
</script>
@endscript
