<?php

use App\Models\Ticket;
use App\Models\TicketDepartment;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('مدیریت درخواست‌ها')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(history: true)]
    public string $status = '';

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(as: 'dept', history: true)]
    public string $departmentId = '';

    #[Url(history: true)]
    public string $priority = '';

    /** @var array<int, string> */
    public array $selected = [];

    protected function canManageAllTickets(): bool
    {
        return auth()->user()->can('manage-tickets');
    }

    protected function scopedTicketsQuery(): Builder
    {
        $query = Ticket::query();

        if (! $this->canManageAllTickets()) {
            $query->whereIn('department_id', auth()->user()->managedTicketDepartmentIds());
        }

        return $query;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search', 'departmentId', 'priority'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function resetFilters(): void
    {
        $this->reset('status', 'search', 'departmentId', 'priority', 'selected');
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        $counts = $this->scopedTicketsQuery()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ['' => $counts->sum()] + collect(Ticket::STATUSES)
            ->map(fn (string $label, string $key): int => (int) ($counts[$key] ?? 0))
            ->all();
    }

    #[Computed]
    public function departments()
    {
        return TicketDepartment::query()
            ->when(! $this->canManageAllTickets(), fn ($q) => $q->whereIn('id', auth()->user()->managedTicketDepartmentIds()))
            ->ordered()
            ->get(['id', 'name', 'is_active']);
    }

    #[Computed]
    public function tickets()
    {
        $term = trim($this->search);

        return $this->scopedTicketsQuery()
            ->with([
                'user:id,first_name,last_name,mobile,email,username',
                'department:id,name',
                'latestStaffReply.user:id,first_name,last_name,username',
            ])
            ->withCount(['messages', 'attachments'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->departmentId === 'none' && $this->canManageAllTickets(), fn ($q) => $q->whereNull('department_id'))
            ->when($this->departmentId !== '' && $this->departmentId !== 'none', fn ($q) => $q->where('department_id', $this->departmentId))
            ->when($this->priority !== '', fn ($q) => $q->where('priority', $this->priority))
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';

                $q->where(fn ($w) => $w->where('ticket_number', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('username', 'like', $like)));
            })
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id')
            ->paginate(15);
    }

    public function setStatus(int $id, string $status): void
    {
        if (! array_key_exists($status, Ticket::STATUSES)) {
            return;
        }

        $ticket = $this->scopedTicketsQuery()->find($id);

        if (! $ticket) {
            return;
        }

        $payload = ['status' => $status];

        if ($status === 'closed') {
            $payload['closed_at'] = now();
            $payload['closed_by'] = auth()->id();
        } else {
            $payload['closed_at'] = null;
            $payload['closed_by'] = null;
        }

        $ticket->update($payload);

        $this->dispatch('notify', type: 'success', message: 'وضعیت درخواست به «'.Ticket::STATUSES[$status].'» تغییر کرد.');
    }

    public function deleteTicket(int $id): void
    {
        abort_unless($this->canManageAllTickets(), 403);

        $ticket = Ticket::find($id);

        if (! $ticket) {
            $this->dispatch('notify', type: 'error', message: 'درخواست مورد نظر پیدا نشد.');

            return;
        }

        $ticket->delete();
        $this->selected = array_values(array_diff($this->selected, [(string) $id]));

        $this->dispatch('notify', type: 'success', message: 'درخواست با موفقیت حذف شد.');
    }

    public function selectPage(): void
    {
        $ids = $this->tickets->pluck('id')->map(fn ($id): string => (string) $id)->all();

        $this->selected = count(array_diff($ids, $this->selected)) === 0 ? [] : $ids;
    }

    public function bulk(string $action): void
    {
        if (empty($this->selected)) {
            return;
        }

        $query = $this->scopedTicketsQuery()->whereKey($this->selected);
        $tickets = $query->get(['id']);

        if ($tickets->isEmpty()) {
            $this->selected = [];

            return;
        }

        $count = $tickets->count();

        if ($action === 'delete') {
            abort_unless($this->canManageAllTickets(), 403);
            Ticket::whereKey($tickets->pluck('id'))->get()->each->delete();
            $message = "{$count} درخواست حذف شد.";
        } elseif (array_key_exists($action, Ticket::STATUSES)) {
            $payload = ['status' => $action];

            if ($action === 'closed') {
                $payload['closed_at'] = now();
                $payload['closed_by'] = auth()->id();
            } else {
                $payload['closed_at'] = null;
                $payload['closed_by'] = null;
            }

            Ticket::whereKey($tickets->pluck('id'))->update($payload);
            $message = "وضعیت {$count} درخواست به «".Ticket::STATUSES[$action].'» تغییر کرد.';
        } else {
            return;
        }

        $this->selected = [];
        $this->dispatch('notify', type: 'success', message: $message);
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0">مدیریت درخواست‌ها</h5>
        @can('manage-ticket-departments')
            <a href="{{ route('ticket-departments.index') }}" class="btn btn-outline-secondary">مدیریت بخش‌های پشتیبانی</a>
        @endcan
    </div>

    <ul class="nav nav-pills mb-3 gap-2">
        @foreach (['' => 'همه'] + \App\Models\Ticket::STATUSES as $key => $label)
            <li class="nav-item">
                <button type="button" wire:click="$set('status', '{{ $key }}')"
                        @class(['nav-link', 'active' => $status === $key])>
                    {{ $label }}
                    <span @class([
                        'badge ms-1',
                        'bg-danger' => $key === 'open' && ($this->counts[$key] ?? 0) > 0,
                        'bg-secondary' => ! ($key === 'open' && ($this->counts[$key] ?? 0) > 0),
                    ])>{{ $this->counts[$key] ?? 0 }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="card ticket-filter-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="search" class="form-label">جستجو</label>
                    <input type="text" id="search" wire:model.live.debounce.400ms="search" class="form-control"
                           placeholder="شماره درخواست، موضوع، نام یا موبایل کاربر">
                </div>

                <div class="col-md-3">
                    <label for="departmentId" class="form-label">بخش پشتیبانی</label>
                    <select id="departmentId" wire:model.live="departmentId" class="form-select">
                        <option value="">همه بخش‌ها</option>
                        @foreach ($this->departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}{{ $department->is_active ? '' : ' (غیرفعال)' }}</option>
                        @endforeach
                        @can('manage-tickets')
                            <option value="none">بدون بخش</option>
                        @endcan
                    </select>
                </div>

                <div class="col-md-3">
                    <label for="priority" class="form-label">اولویت</label>
                    <select id="priority" wire:model.live="priority" class="form-select">
                        <option value="">همه</option>
                        @foreach (\App\Models\Ticket::PRIORITIES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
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
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <button type="button" wire:click="selectPage" class="btn btn-sm btn-outline-secondary">انتخاب همه این صفحه</button>

                @if ($selected)
                    <span class="text-muted small mx-1">{{ count($selected) }} مورد انتخاب شده:</span>
                    <button type="button" wire:click="bulk('open')" class="btn btn-sm btn-hamin-accent">باز</button>
                    <button type="button" wire:click="bulk('pending')" class="btn btn-sm btn-outline-secondary">در حال بررسی</button>
                    <button type="button" wire:click="bulk('answered')" class="btn btn-sm btn-primary">پاسخ داده شده</button>
                    <button type="button" wire:click="bulk('closed')" class="btn btn-sm btn-ticket-close">بستن</button>
                    @can('manage-tickets')
                        <button type="button" class="btn btn-sm btn-danger"
                                x-on:click="confirmDelete(() => $wire.bulk('delete'), '{{ count($selected) }} درخواست انتخاب شده حذف خواهند شد.')">حذف</button>
                    @endcan
                @endif
            </div>

            <div class="table-responsive ticket-table-wrap" wire:loading.class="opacity-50">
                <table class="table table-hover align-middle ticket-table ticket-responsive-table mb-0">
                    <thead>
                    <tr>
                        <th style="width: 36px;"></th>
                        <th>شماره</th>
                        <th>موضوع</th>
                        <th>کاربر</th>
                        <th>بخش</th>
                        <th>اولویت</th>
                        <th>پاسخ‌دهنده</th>
                        <th>وضعیت</th>
                        <th>آخرین فعالیت</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($this->tickets as $ticket)
                        @php
                            $responder = $ticket->latestStaffReply?->user;
                            $responderName = $responder
                                ? (trim($responder->first_name.' '.$responder->last_name) ?: $responder->username)
                                : null;
                        @endphp
                        <tr wire:key="ticket-{{ $ticket->id }}" class="ticket-mobile-card">
                            <td data-label="انتخاب">
                                <input type="checkbox" class="form-check-input" value="{{ $ticket->id }}" wire:model.live="selected">
                            </td>
                            <td data-label="شماره">
                                <a href="{{ route('tickets.show', ['ticket' => $ticket]) }}" class="text-decoration-none">
                                    <span class="ticket-code">{{ $ticket->ticket_number }}</span>
                                </a>
                            </td>
                            <td data-label="موضوع" class="ticket-cell-full">
                                <a href="{{ route('tickets.show', ['ticket' => $ticket]) }}" class="fw-semibold text-body text-decoration-none d-block ticket-subject-title">
                                    {{ \Illuminate\Support\Str::limit($ticket->subject, 55) }}
                                </a>
                                <small class="text-muted">
                                    {{ $ticket->messages_count }} پیام
                                    @if ($ticket->attachments_count > 0)
                                        · {{ $ticket->attachments_count }} پیوست
                                    @endif
                                </small>
                            </td>
                            <td data-label="کاربر">
                                <div>
                                    @if ($ticket->user)
                                        <div class="fw-medium">{{ trim($ticket->user->first_name.' '.$ticket->user->last_name) ?: $ticket->user->username }}</div>
                                        <small class="text-muted" dir="ltr">{{ $ticket->user->mobile ?: $ticket->user->email }}</small>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="بخش">
                                @if ($ticket->department)
                                    <span class="ticket-tag ticket-dept-tag">{{ $ticket->department->name }}</span>
                                @else
                                    <span class="text-muted small">بدون بخش</span>
                                @endif
                            </td>
                            <td data-label="اولویت">
                                <span class="{{ $ticket->priorityBadgeClass() }}">{{ $ticket->priorityLabel() }}</span>
                            </td>
                            <td data-label="پاسخ‌دهنده">
                                @if ($responderName)
                                    <span class="small">{{ $responderName }}</span>
                                @else
                                    <span class="text-muted small">بدون پاسخ</span>
                                @endif
                            </td>
                            <td data-label="وضعیت">
                                <span class="{{ $ticket->statusBadgeClass() }}">{{ $ticket->statusLabel() }}</span>
                            </td>
                            <td data-label="آخرین فعالیت">
                                <small class="text-muted" dir="ltr">
                                    {{ jdate(($ticket->last_reply_at ?? $ticket->created_at)->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}
                                </small>
                            </td>
                            <td data-label="عملیات">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <a href="{{ route('tickets.show', ['ticket' => $ticket]) }}" title="مشاهده و پاسخ">
                                        <i class="list-icon" data-feather="message-circle"></i>
                                    </a>

                                    @if ($ticket->isClosed())
                                        <a href="#" title="بازگشایی درخواستی"
                                           wire:click.prevent="setStatus({{ $ticket->id }}, 'open')">
                                            <i class="text-primary list-icon" data-feather="rotate-ccw"></i>
                                        </a>
                                    @else
                                        <a href="#" title="بستن درخواستی"
                                           wire:click.prevent="setStatus({{ $ticket->id }}, 'closed')">
                                            <i class="list-icon" style="color: #f16021;" data-feather="x-circle"></i>
                                        </a>
                                    @endif

                                    @can('manage-tickets')
                                        <a href="#" title="حذف"
                                           x-on:click.prevent="confirmDelete(() => $wire.deleteTicket({{ $ticket->id }}), @js('درخواستی «'.$ticket->ticket_number.' - '.\Illuminate\Support\Str::limit($ticket->subject, 50).'» حذف خواهد شد.'))">
                                            <i class="text-danger list-icon" data-feather="trash"></i>
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-5">درخواستی پیدا نشد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $this->tickets->links() }}
            </div>
        </div>
    </div>
</div>
