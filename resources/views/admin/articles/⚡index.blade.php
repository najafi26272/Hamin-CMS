<?php

use App\Models\Category;
use App\Models\Post;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('نوشته‌های سایت')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    #[Url(as: 'category', history: true)]
    public string $categoryId = '';

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status', 'categoryId'])) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'status', 'categoryId');
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        $counts = Post::articles()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            '' => $counts->sum(),
            'published' => $counts['published'] ?? 0,
            'draft' => $counts['draft'] ?? 0,
        ];
    }

    #[Computed]
    public function categoryOptions(): array
    {
        return Category::treeOptions();
    }

    #[Computed]
    public function articles()
    {
        $term = trim($this->search);

        return Post::articles()
            ->with(['user:id,first_name,last_name', 'categories:id,name'])
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->categoryId !== '', function ($q) {
                $category = Category::find($this->categoryId);
                $ids = $category ? $category->selfAndDescendantIds() : [(int) $this->categoryId];
                $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids));
            })
            ->latest('id')
            ->paginate(10);
    }

    public ?int $viewingId = null;

    public function showArticle(int $id): void
    {
        $this->viewingId = $id;
    }

    public function closeArticle(): void
    {
        $this->viewingId = null;
    }

    #[Computed]
    public function viewingArticle(): ?Post
    {
        if (! $this->viewingId) {
            return null;
        }

        return Post::articles()->with(['user', 'categories:id,name', 'tags:id,name'])->find($this->viewingId);
    }

    public function deleteArticle(int $id): void
    {
        $post = Post::articles()->find($id);

        if (! $post) {
            $this->dispatch('notify', type: 'error', message: 'نوشته مورد نظر پیدا نشد.');

            return;
        }

        if (Gate::denies('delete-article', $post)) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی حذف این نوشته را ندارید.');

            return;
        }

        $post->delete();

        $this->dispatch('notify', type: 'success', message: 'نوشته با موفقیت حذف شد.');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">نوشته‌های سایت</h5>
        @can('create-article')
            <a href="{{ route('articles.create') }}" class="btn btn-primary">ثبت نوشته جدید</a>
        @endcan
    </div>

    <ul class="nav nav-pills mb-3 gap-2">
        @foreach (['' => 'همه', 'published' => 'منتشر شده', 'draft' => 'پیش‌نویس'] as $key => $label)
            <li class="nav-item">
                <button type="button" wire:click="$set('status', '{{ $key }}')" @class(['nav-link', 'active' => $status === $key])>
                    {{ $label }}
                    <span class="badge bg-secondary ms-1">{{ $this->counts[$key] }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label for="search" class="form-label">جستجو</label>
                    <input type="text" id="search" wire:model.live.debounce.400ms="search" class="form-control" placeholder="عنوان یا slug">
                </div>
                <div class="col-md-5">
                    <label for="categoryId" class="form-label">دسته‌بندی</label>
                    <select id="categoryId" wire:model.live="categoryId" class="form-select">
                        <option value="">همه دسته‌بندی‌ها</option>
                        @foreach ($this->categoryOptions as $option)
                            <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="button" wire:click="resetFilters" class="btn btn-outline-secondary w-100">پاک کردن</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive" wire:loading.class="opacity-50">
                <table class="table table-hover align-middle">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>عنوان</th>
                        <th>دسته‌بندی‌ها</th>
                        <th>نویسنده</th>
                        <th>وضعیت</th>
                        <th>تاریخ انتشار</th>
                        <th>بازدید</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($this->articles as $article)
                        <tr wire:key="article-{{ $article->id }}" wire:click="showArticle({{ $article->id }})" class="post-row" title="نمایش محتوا">
                            <td>{{ $this->articles->firstItem() + $loop->index }}</td>
                            <td>
                                <div class="d-flex align-items-center">
                                    @if ($article->image_url)
                                        <img src="{{ $article->image_url }}" class="rounded me-2" width="48" height="36" style="object-fit: cover" alt="">
                                    @endif
                                    <div>
                                        <div>{{ \Illuminate\Support\Str::limit($article->title, 50) }}</div>
                                        <small class="text-muted" dir="auto">{{ \Illuminate\Support\Str::limit($article->slug, 40) }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                @forelse ($article->categories as $category)
                                    <span class="badge bg-secondary">{{ $category->name }}</span>
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                            </td>
                            <td>{{ $article->user?->first_name }} {{ $article->user?->last_name }}</td>
                            <td>
                                @if ($article->status === 'draft')
                                    <span class="badge bg-warning text-dark">پیش‌نویس</span>
                                @elseif ($article->published_at?->isFuture())
                                    <span class="badge bg-info text-dark">زمان‌بندی شده</span>
                                @else
                                    <span class="badge bg-success">منتشر شده</span>
                                @endif
                            </td>
                            <td dir="ltr" class="text-end">{{ $article->published_at_jalali ?? '—' }}</td>
                            <td>{{ number_format($article->views_count) }}</td>
                            <td class="text-nowrap" x-on:click.stop>
                                @if ($article->status === 'published' && $article->published_at?->isPast())
                                    <a href="{{ $article->url }}" target="_blank" rel="noopener" title="نمایش در سایت">
                                        <i class="text-info list-icon" data-feather="external-link"></i>
                                    </a>
                                @endif

                                @can('update-article', $article)
                                    <a href="{{ route('articles.edit', ['post' => $article]) }}" title="ویرایش">
                                        <i class="list-icon" data-feather="edit"></i>
                                    </a>
                                @endcan

                                @can('delete-article', $article)
                                    <a href="#" title="حذف"
                                       x-on:click.prevent="confirmDelete(() => $wire.deleteArticle({{ $article->id }}), @js('نوشته «'.\Illuminate\Support\Str::limit($article->title, 60).'» حذف خواهد شد.'))">
                                        <i class="text-danger list-icon" data-feather="trash"></i>
                                    </a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">نوشته‌ای پیدا نشد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $this->articles->links() }}
            </div>
        </div>
    </div>

    @if ($p = $this->viewingArticle)
        <div class="modal d-block" tabindex="-1" wire:key="article-modal-{{ $p->id }}"
             x-data x-on:keydown.escape.window="$wire.closeArticle()" x-on:click.self="$wire.closeArticle()">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title mb-1">{{ $p->title }}</h5>
                            @if ($p->status === 'draft')
                                <span class="badge bg-warning text-dark">پیش‌نویس</span>
                            @else
                                <span class="badge bg-success">منتشر شده</span>
                            @endif
                            @foreach ($p->categories as $category)
                                <span class="badge bg-secondary">{{ $category->name }}</span>
                            @endforeach
                        </div>
                        <button type="button" class="btn-close ms-0" wire:click="closeArticle" aria-label="بستن"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-4">
                            <div class="col-lg-8">
                                <div class="text-muted small mb-1">متن نوشته</div>
                                <div class="preview-content">
                                    @if ($p->content)
                                        {!! \App\Support\HtmlSanitizer::clean($p->content) !!}
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-lg-4">
                                @if ($p->image_url)
                                    <img src="{{ $p->image_url }}" class="preview-poster mb-3" alt="">
                                @endif
                                <ul class="list-unstyled preview-meta mb-0">
                                    <li><span>ثبت کننده</span>{{ $p->user?->first_name }} {{ $p->user?->last_name }}</li>
                                    <li><span>تاریخ ثبت</span><bdi>{{ jdate($p->created_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></li>
                                    <li><span>تاریخ انتشار</span><bdi>{{ $p->published_at_jalali ?? '—' }}</bdi></li>
                                    <li><span>slug</span><bdi>{{ $p->slug }}</bdi></li>
                                    @if ($p->tags->isNotEmpty())
                                        <li><span>برچسب‌ها</span>
                                            @foreach ($p->tags as $tag)
                                                <span class="badge bg-light text-dark border">#{{ $tag->name }}</span>
                                            @endforeach
                                        </li>
                                    @endif
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        @can('update-article', $p)
                            <a href="{{ route('articles.edit', ['post' => $p]) }}" class="btn btn-primary">ویرایش</a>
                        @endcan
                        <button type="button" class="btn btn-secondary" wire:click="closeArticle">بستن</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-backdrop show"></div>
    @endif
</div>
