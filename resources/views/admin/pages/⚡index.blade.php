<?php

use App\Models\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('مدیریت برگه‌ها')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status'])) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    #[Computed]
    public function pages()
    {
        $term = trim($this->search);

        return Page::query()
            ->with('user:id,first_name,last_name')
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->latest('id')
            ->paginate(10);
    }

    public function toggleActive(int $id): void
    {
        if (Gate::denies('manage-pages')) {
            return;
        }

        $page = Page::find($id);
        if (! $page) {
            return;
        }

        $page->update(['is_active' => ! $page->is_active]);
    }

    public function deletePage(int $id): void
    {
        if (Gate::denies('manage-pages')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی حذف برگه را ندارید.');

            return;
        }

        $page = Page::find($id);
        if (! $page) {
            $this->dispatch('notify', type: 'error', message: 'برگه مورد نظر پیدا نشد.');

            return;
        }

        $page->delete();
        $this->dispatch('notify', type: 'success', message: 'برگه با موفقیت حذف شد.');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">مدیریت برگه‌ها</h5>
        <a href="{{ route('pages.create') }}" class="btn btn-primary">ثبت برگه جدید</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="search" class="form-label">جستجو</label>
                    <input type="text" id="search" wire:model.live.debounce.400ms="search" class="form-control" placeholder="عنوان یا slug برگه">
                </div>
                <div class="col-md-4">
                    <label for="status" class="form-label">وضعیت</label>
                    <select id="status" wire:model.live="status" class="form-select">
                        <option value="">همه</option>
                        <option value="active">فعال</option>
                        <option value="inactive">غیرفعال</option>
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
                        <th>آدرس برگه</th>
                        <th>ثبت‌کننده</th>
                        <th>وضعیت</th>
                        <th>آخرین ویرایش</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($this->pages as $page)
                        <tr wire:key="page-{{ $page->id }}">
                            <td>{{ $this->pages->firstItem() + $loop->index }}</td>
                            <td>
                                <div class="d-flex align-items-center">
                                    @if ($page->image_url)
                                        <img src="{{ $page->image_url }}" class="rounded me-2" width="48" height="36" style="object-fit: cover" alt="">
                                    @endif
                                    <div>
                                        <span>{{ \Illuminate\Support\Str::limit($page->title, 50) }}</span>
                                        @if ($page->usesBuilder() || $page->is_homepage)
                                            <div class="d-flex flex-wrap gap-1 mt-1">
                                                @if ($page->is_homepage)
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle fw-normal">
                                                        صفحه اصلی
                                                    </span>
                                                @endif
                                                @if ($page->usesBuilder())
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle fw-normal">
                                                        برگه‌ساز
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td dir="ltr" class="text-end">
                                <small class="text-muted">/{{ $page->slug }}</small>
                            </td>
                            <td>{{ $page->user?->first_name }} {{ $page->user?->last_name }}</td>
                            <td>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           @checked($page->is_active) wire:click="toggleActive({{ $page->id }})">
                                    <span class="small {{ $page->is_active ? 'text-success' : 'text-muted' }}">
                                        {{ $page->is_active ? 'فعال' : 'غیرفعال' }}
                                    </span>
                                </div>
                            </td>
                            <td dir="ltr" class="text-end">
                                {{ jdate($page->updated_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}
                            </td>
                            <td class="text-nowrap">
                                @if ($page->is_active)
                                    <a href="{{ $page->url }}" target="_blank" rel="noopener" title="نمایش در سایت">
                                        <i class="text-info list-icon" data-feather="external-link"></i>
                                    </a>
                                @else
                                    <a href="{{ route('pages.preview', ['page' => $page]) }}" target="_blank" rel="noopener" title="پیش‌نمایش برگه (بدون انتشار)">
                                        <i class="text-warning list-icon" data-feather="eye"></i>
                                    </a>
                                @endif
                                <a href="{{ route('pages.edit', ['page' => $page]) }}" title="ویرایش">
                                    <i class="list-icon" data-feather="edit"></i>
                                </a>
                                <a href="#" title="حذف"
                                   x-on:click.prevent="confirmDelete(() => $wire.deletePage({{ $page->id }}), @js('برگه «'.\Illuminate\Support\Str::limit($page->title, 60).'» حذف خواهد شد.'))">
                                    <i class="text-danger list-icon" data-feather="trash"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">برگه‌ای ثبت نشده است.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $this->pages->links() }}
            </div>
        </div>
    </div>
</div>
