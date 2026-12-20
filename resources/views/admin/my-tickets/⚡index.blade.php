<?php

use App\Models\Ticket;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('پشتیبانی')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(history: true)]
    public string $status = '';

    #[Url(as: 'q', history: true)]
    public string $search = '';

    public function mount()
    {
        if (auth()->user()->can('manage-tickets')) {
            return $this->redirectRoute('tickets.index');
        }

        return null;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('status', 'search');
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        $counts = Ticket::query()
            ->where('user_id', auth()->id())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ['' => $counts->sum()] + collect(Ticket::STATUSES)
            ->map(fn (string $label, string $key): int => (int) ($counts[$key] ?? 0))
            ->all();
    }

    #[Computed]
    public function tickets()
    {
        $term = trim($this->search);

        return Ticket::query()
            ->where('user_id', auth()->id())
            ->with('department:id,name')
            ->withCount(['publicMessages'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';

                $q->where(fn ($w) => $w->where('ticket_number', 'like', $like)
                    ->orWhere('subject', 'like', $like));
            })
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id')
            ->paginate(12);
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0">درخواست‌های من</h5>
        <a href="{{ route('my-tickets.create') }}" class="btn btn-primary btn-icon-text">
            <span wire:ignore><i class="btn-icon-prepend" data-feather="plus-circle"></i></span>
            ثبت درخواست جدید
        </a>
    </div>

    <ul class="nav nav-pills mb-3 gap-2">
        @foreach (['' => 'همه'] + \App\Models\Ticket::STATUSES as $key => $label)
            <li class="nav-item">
                <button type="button" wire:click="$set('status', '{{ $key }}')"
                        @class(['nav-link', 'active' => $status === $key])>
                    {{ $label }}
                    <span @class([
                        'badge ms-1',
                        'bg-success' => $key === 'answered' && ($this->counts[$key] ?? 0) > 0,
                        'bg-secondary' => ! ($key === 'answered' && ($this->counts[$key] ?? 0) > 0),
                    ])>{{ $this->counts[$key] ?? 0 }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="card ticket-filter-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-9">
                    <label for="search" class="form-label">جستجو</label>
                    <input type="text" id="search" wire:model.live.debounce.400ms="search" class="form-control"
                           placeholder="شماره درخواست یا موضوع">
                </div>
                <div class="col-md-3">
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
                        <th>شماره درخواست</th>
                        <th>موضوع</th>
                        <th>بخش مربوطه</th>
                        <th>اولویت</th>
                        <th>وضعیت</th>
                        <th>آخرین بروزرسانی</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($this->tickets as $ticket)
                        <tr wire:key="my-ticket-{{ $ticket->id }}" class="ticket-mobile-card">
                            <td data-label="شماره درخواست">
                                <a href="{{ route('my-tickets.show', ['ticket' => $ticket]) }}" class="text-decoration-none">
                                    <span class="ticket-code">{{ $ticket->ticket_number }}</span>
                                </a>
                            </td>
                            <td data-label="موضوع" class="ticket-cell-full">
                                <a href="{{ route('my-tickets.show', ['ticket' => $ticket]) }}" class="fw-semibold text-body text-decoration-none d-block ticket-subject-title">
                                    {{ \Illuminate\Support\Str::limit($ticket->subject, 60) }}
                                </a>
                                <small class="text-muted">{{ $ticket->public_messages_count }} پیام</small>
                            </td>
                            <td data-label="بخش مربوطه">
                                @if ($ticket->department)
                                    <span class="ticket-tag ticket-dept-tag">{{ $ticket->department->name }}</span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td data-label="اولویت">
                                <span class="{{ $ticket->priorityBadgeClass() }}">{{ $ticket->priorityLabel() }}</span>
                            </td>
                            <td data-label="وضعیت">
                                <span class="{{ $ticket->statusBadgeClass() }}">{{ $ticket->statusLabel() }}</span>
                            </td>
                            <td data-label="آخرین بروزرسانی">
                                <small class="text-muted" dir="ltr">
                                    {{ jdate(($ticket->last_reply_at ?? $ticket->created_at)->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}
                                </small>
                            </td>
                            <td data-label="عملیات">
                                <a href="{{ route('my-tickets.show', ['ticket' => $ticket]) }}" class="btn btn-sm btn-outline-primary">
                                    مشاهده
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <div class="mb-2">هنوز درخواستی ثبت نکرده‌اید.</div>
                                <a href="{{ route('my-tickets.create') }}" class="btn btn-sm btn-primary">ثبت اولین درخواست</a>
                            </td>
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
