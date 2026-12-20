<?php

use App\Models\TicketDepartment;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('مدیریت بخش‌های پشتیبانی')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    #[Computed]
    public function departments()
    {
        $term = trim($this->search);

        return TicketDepartment::query()
            ->with('responder:id,first_name,last_name,mobile,username')
            ->withCount([
                'tickets',
                'tickets as open_tickets_count' => fn ($q) => $q->whereIn('status', ['open', 'pending']),
            ])
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';

                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('responder', fn ($u) => $u->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('username', 'like', $like)));
            })
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->ordered()
            ->paginate(15);
    }

    public function toggleActive(int $id): void
    {
        $department = TicketDepartment::findOrFail($id);
        $department->update(['is_active' => ! $department->is_active]);

        $this->dispatch('notify', type: 'success', message: $department->is_active ? 'بخش پشتیبانی فعال شد.' : 'بخش پشتیبانی غیرفعال شد.');
    }

    public function deleteDepartment(int $id): void
    {
        $department = TicketDepartment::find($id);

        if (! $department) {
            $this->dispatch('notify', type: 'error', message: 'بخش پشتیبانی مورد نظر پیدا نشد.');

            return;
        }

        $department->delete();

        $this->dispatch('notify', type: 'success', message: 'بخش پشتیبانی با موفقیت حذف شد.');
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0">مدیریت بخش‌های پشتیبانی</h5>
        <div class="ticket-header-actions d-flex gap-2">
            @can('access-support-panel')
                <a href="{{ route('tickets.index') }}" class="btn btn-outline-secondary">مدیریت پیام‌ها</a>
            @endcan
            <a href="{{ route('ticket-departments.create') }}" class="btn btn-primary btn-icon-text">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="plus-circle"></i></span>
                ثبت بخش جدید
            </a>
        </div>
    </div>

    <div class="card ticket-filter-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="search" class="form-label">جستجو</label>
                    <input type="text"
                           id="search"
                           wire:model.live.debounce.400ms="search"
                           class="form-control"
                           placeholder="نام بخش، توضیحات یا مسئول پاسخگو">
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
            <div class="table-responsive ticket-table-wrap" wire:loading.class="opacity-50">
                <table class="table table-hover align-middle ticket-table ticket-responsive-table mb-0">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>نام بخش</th>
                        <th>مسئول پاسخگو</th>
                        <th>پیام‌ها</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($this->departments as $department)
                        <tr wire:key="ticket-department-{{ $department->id }}" class="ticket-mobile-card">
                            <td data-label="#">{{ $this->departments->firstItem() + $loop->index }}</td>
                            <td data-label="نام بخش" class="ticket-cell-full">
                                <div class="fw-semibold">{{ $department->name }}</div>
                                @if ($department->description)
                                    <small class="text-muted">{{ \Illuminate\Support\Str::limit($department->description, 80) }}</small>
                                @endif
                            </td>
                            <td data-label="مسئول پاسخگو">
                                <div>
                                    @if ($department->responder)
                                        <div class="fw-medium">{{ trim($department->responder->first_name.' '.$department->responder->last_name) ?: $department->responder->username }}</div>
                                        @if ($department->responder->mobile)
                                            <small class="text-muted" dir="ltr">{{ $department->responder->mobile }}</small>
                                        @endif
                                    @else
                                        <span class="text-muted small">— تعیین نشده —</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="پیام‌ها">
                                <div class="d-flex flex-wrap gap-1">
                                    <span class="ticket-tag ticket-status-closed">{{ $department->tickets_count }} کل</span>
                                    @if ($department->open_tickets_count > 0)
                                        <span class="ticket-tag ticket-status-open">{{ $department->open_tickets_count }} فعال</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="وضعیت">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           id="dept-active-{{ $department->id }}"
                                           @checked($department->is_active)
                                           wire:click="toggleActive({{ $department->id }})">
                                    <label class="form-check-label small" for="dept-active-{{ $department->id }}">
                                        {{ $department->is_active ? 'فعال' : 'غیرفعال' }}
                                    </label>
                                </div>
                            </td>
                            <td data-label="عملیات">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <a href="{{ route('ticket-departments.edit', ['department' => $department]) }}" title="ویرایش">
                                        <i class="list-icon" data-feather="edit"></i>
                                    </a>

                                    <a href="#" title="حذف"
                                       x-on:click.prevent="confirmDelete(() => $wire.deleteDepartment({{ $department->id }}), @js('بخش پشتیبانی «'.$department->name.'» حذف خواهد شد.'.($department->tickets_count ? ' پیام‌های قبلی این بخش بدون تغییر باقی می‌مانند.' : '')))">
                                        <i class="text-danger list-icon" data-feather="trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                بخش پشتیبانی پیدا نشد.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $this->departments->links() }}
            </div>
        </div>
    </div>
</div>
