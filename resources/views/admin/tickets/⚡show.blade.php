<?php

use App\Models\Ticket;
use App\Models\TicketDepartment;
use App\Models\TicketMessage;
use App\Services\AmootService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public Ticket $ticket;

    public string $status = '';

    public string $priority = '';

    public string $department_id = '';

    public string $replyMode = 'reply';

    public string $replyBody = '';

    public string $replyStatus = 'answered';

    /** @var array<int, mixed> */
    public array $attachments = [];

    public function mount(Ticket $ticket): void
    {
        abort_unless(auth()->user()->can('handle-ticket', $ticket), 403);

        $this->ticket = $ticket;
        $this->syncMeta();
    }

    protected function canManageAllTickets(): bool
    {
        return auth()->user()->can('manage-tickets');
    }

    protected function syncMeta(): void
    {
        $this->ticket->refresh();
        $this->ticket->load(['user', 'department', 'latestStaffReply.user', 'closer']);
        $this->status = $this->ticket->status;
        $this->priority = $this->ticket->priority;
        $this->department_id = (string) ($this->ticket->department_id ?? '');
    }

    #[Computed]
    public function ticketMessages()
    {
        return $this->ticket->messages()
            ->with(['user:id,first_name,last_name,username,avatar', 'attachments'])
            ->get();
    }

    #[Computed]
    public function departments()
    {
        return TicketDepartment::query()
            ->when(! $this->canManageAllTickets(), fn ($q) => $q->whereIn('id', auth()->user()->managedTicketDepartmentIds()))
            ->ordered()
            ->get(['id', 'name', 'is_active']);
    }

    public function updateSettings(): void
    {
        abort_unless(auth()->user()->can('handle-ticket', $this->ticket), 403);

        $departmentRules = $this->canManageAllTickets()
            ? ['nullable', Rule::exists('ticket_departments', 'id')]
            : ['required', Rule::in(auth()->user()->managedTicketDepartmentIds())];

        $this->validate([
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
            'priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'department_id' => $departmentRules,
        ]);

        $payload = [
            'status' => $this->status,
            'priority' => $this->priority,
            'department_id' => $this->department_id !== '' ? (int) $this->department_id : null,
        ];

        if ($this->status === 'closed' && $this->ticket->status !== 'closed') {
            $payload['closed_at'] = now();
            $payload['closed_by'] = auth()->id();
        } elseif ($this->status !== 'closed' && $this->ticket->status === 'closed') {
            $payload['closed_at'] = null;
            $payload['closed_by'] = null;
        }

        $this->ticket->update($payload);
        $this->syncMeta();

        $this->dispatch('notify', type: 'success', message: 'تنظیمات درخواست ذخیره شد.');
    }

    public function toggleClose(): void
    {
        abort_unless(auth()->user()->can('handle-ticket', $this->ticket), 403);

        if ($this->ticket->isClosed()) {
            $this->ticket->update([
                'status' => 'open',
                'closed_at' => null,
                'closed_by' => null,
            ]);
            $message = 'درخواست دوباره باز شد.';
        } else {
            $this->ticket->update([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => auth()->id(),
            ]);
            $message = 'درخواست بسته شد.';
        }

        $this->syncMeta();
        $this->dispatch('notify', type: 'success', message: $message);
    }

    public function removeAttachment(int $index): void
    {
        if (isset($this->attachments[$index])) {
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    public function sendReply(AmootService $amoot): void
    {
        abort_unless(auth()->user()->can('handle-ticket', $this->ticket), 403);

        $isInternal = $this->replyMode === 'internal';

        try {
            $this->validate(
                [
                    'replyBody' => ['required', 'string', 'min:2', 'max:10000'],
                    'replyStatus' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
                    'attachments' => ['array', 'max:'.Ticket::MAX_ATTACHMENTS],
                    'attachments.*' => ['file', 'max:'.Ticket::MAX_ATTACHMENT_KB, 'mimes:'.Ticket::ALLOWED_ATTACHMENT_MIMES],
                ],
                [
                    'replyBody.required' => 'متن پیام را وارد کنید.',
                    'replyBody.min' => 'متن پیام خیلی کوتاه است.',
                    'replyBody.max' => 'متن پیام نباید بیشتر از ۱۰۰۰۰ کاراکتر باشد.',
                    'attachments.max' => 'حداکثر '.Ticket::MAX_ATTACHMENTS.' فایل می‌توان پیوست کرد.',
                    'attachments.*.max' => 'حجم هر فایل پیوست نباید بیشتر از ۵ مگابایت باشد.',
                    'attachments.*.mimes' => 'فرمت فایل مجاز نیست (فرمت‌های مجاز: تصویر، PDF، ZIP، Word و TXT).',
                ]
            );
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم پاسخ را بررسی کنید.');
            throw $e;
        }

        DB::transaction(function () use ($isInternal): void {
            $message = $this->ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => trim($this->replyBody),
                'is_staff' => true,
                'is_internal' => $isInternal,
            ]);

            if (! empty($this->attachments)) {
                $message->storeAttachments($this->attachments);
            }

            if (! $isInternal) {
                $now = now();
                $update = [
                    'status' => $this->replyStatus,
                    'last_reply_at' => $now,
                    'last_reply_by' => auth()->id(),
                ];

                if ($this->replyStatus === 'closed') {
                    $update['closed_at'] = $now;
                    $update['closed_by'] = auth()->id();
                } else {
                    $update['closed_at'] = null;
                    $update['closed_by'] = null;
                }

                $this->ticket->update($update);
            }
        });

        $this->reset('replyBody', 'attachments');
        $this->resetValidation();
        unset($this->ticketMessages);
        $this->syncMeta();

        if (! $isInternal && $this->ticket->user?->mobile) {
            $recipient = $this->ticket->user;
            $fullName = trim($recipient->first_name.' '.$recipient->last_name) ?: ($recipient->username ?: 'کاربر گرامی');
            $amoot->sendTicketReplyNotification($recipient->mobile, $fullName, $this->ticket->subject);
        }

        $this->dispatch(
            'notify',
            type: 'success',
            message: $isInternal ? 'یادداشت داخلی ثبت شد.' : 'پاسخ شما با موفقیت ارسال شد.'
        );
    }

    public function deleteMessage(int $messageId): void
    {
        abort_unless($this->canManageAllTickets(), 403);

        $message = TicketMessage::where('ticket_id', $this->ticket->id)->find($messageId);

        if (! $message) {
            return;
        }

        $message->delete();
        unset($this->ticketMessages);
        $this->syncMeta();

        $this->dispatch('notify', type: 'success', message: 'پیام حذف شد.');
    }

    public function deleteTicket()
    {
        abort_unless($this->canManageAllTickets(), 403);

        $number = $this->ticket->ticket_number;
        $this->ticket->delete();

        session()->flash('success', 'درخواست '.$number.' با موفقیت حذف شد.');

        return $this->redirectRoute('tickets.index');
    }
};
?>

@php
    $latestResponder = $ticket->latestStaffReply?->user;
    $latestResponderName = $latestResponder
        ? (trim($latestResponder->first_name.' '.$latestResponder->last_name) ?: $latestResponder->username)
        : null;
@endphp

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-3">
        <div class="min-w-0">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <span class="ticket-code">{{ $ticket->ticket_number }}</span>
                <span class="{{ $ticket->statusBadgeClass() }}">وضعیت :  {{ $ticket->statusLabel() }}</span>
                <span class="{{ $ticket->priorityBadgeClass() }}">اولویت :  {{ $ticket->priorityLabel() }}</span>
                @if ($ticket->department)
                    <span class="ticket-tag ticket-dept-tag">بخش مربوطه : {{ $ticket->department->name }}</span>
                @endif
            </div>
            <h5 class="mb-0 ticket-subject-title">{{ $ticket->subject }}</h5>
        </div>

        <div class="ticket-header-actions d-flex gap-2 flex-wrap">
            <button type="button" wire:click="toggleClose"
                    @class(['btn btn-icon-text', 'btn-ticket-reopen' => $ticket->isClosed(), 'btn-ticket-close' => ! $ticket->isClosed()])>
                @if ($ticket->isClosed())
                    <span wire:ignore><i class="btn-icon-prepend" data-feather="rotate-ccw"></i></span>
                    بازگشایی درخواست
                @else
                    <span wire:ignore><i class="btn-icon-prepend" data-feather="x-circle"></i></span>
                    بستن درخواست
                @endif
            </button>

            <a href="{{ route('tickets.index') }}" class="btn btn-outline-secondary btn-icon-text">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
                بازگشت به لیست
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8 min-w-0">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title mb-3">تاریخچه گفتگو ({{ $this->ticketMessages->count() }})</h6>

                    <div class="ticket-thread">
                        @forelse ($this->ticketMessages as $message)
                            @php
                                $authorName = $message->user
                                    ? (trim($message->user->first_name.' '.$message->user->last_name) ?: $message->user->username)
                                    : 'کاربر حذف‌شده';
                            @endphp
                            <div wire:key="ticket-message-{{ $message->id }}"
                                 @class([
                                     'ticket-msg',
                                     'ticket-msg-internal' => $message->is_internal,
                                     'ticket-msg-staff' => $message->is_staff && ! $message->is_internal,
                                     'ticket-msg-user' => ! $message->is_staff,
                                 ])>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                        <div class="ticket-msg-avatar">{{ mb_substr($authorName, 0, 1) }}</div>
                                        <div class="min-w-0">
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <strong class="text-truncate">{{ $authorName }}</strong>
                                                @if ($message->is_internal)
                                                    <span class="ticket-tag ticket-role-internal">یادداشت داخلی</span>
                                                @elseif ($message->is_staff)
                                                    <span class="ticket-tag ticket-role-staff">پاسخ پشتیبانی</span>
                                                @else
                                                    <span class="ticket-tag ticket-role-user">کاربر</span>
                                                @endif
                                            </div>
                                            <small class="text-muted" dir="ltr">
                                                {{ jdate($message->created_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}
                                            </small>
                                        </div>
                                    </div>

                                    @can('manage-tickets')
                                        <button type="button" class="btn btn-sm btn-link text-danger p-0 flex-shrink-0" title="حذف پیام"
                                                x-on:click="confirmDelete(() => $wire.deleteMessage({{ $message->id }}), 'این پیام و پیوست‌های آن حذف خواهند شد.')">
                                            <span wire:ignore><i data-feather="trash-2" style="width: 15px; height: 15px;"></i></span>
                                        </button>
                                    @endcan
                                </div>

                                <div class="ticket-msg-body">{!! nl2br(e($message->body)) !!}</div>

                                @if ($message->attachments->isNotEmpty())
                                    <div class="ticket-attachments mt-3 pt-2 border-top d-flex flex-wrap gap-2">
                                        @foreach ($message->attachments as $attachment)
                                            <a href="{{ route('tickets.attachments.download', ['attachment' => $attachment]) }}"
                                               class="ticket-attachment-chip">
                                                <span class="flex-shrink-0" wire:ignore><i data-feather="paperclip" style="width: 14px; height: 14px;"></i></span>
                                                <span>{{ $attachment->original_name }}</span>
                                                <small class="text-muted flex-shrink-0">({{ $attachment->formattedSize() }})</small>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">هنوز پیامی برای این درخواست ثبت نشده است.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">

                    @if ($replyMode === 'internal')
                        <div class="ticket-internal-notice mb-3">
                            یادداشت داخلی فقط برای مدیران و کارشناسان پشتیبانی قابل مشاهده است و به کاربر نمایش داده نمی‌شود.
                        </div>
                    @endif

                    <form wire:submit="sendReply" novalidate>
                        <div class="mb-3">
                            <label for="replyBody" class="form-label">
                                {{ $replyMode === 'internal' ? 'متن یادداشت داخلی' : 'متن پاسخ' }}
                                <span class="text-danger">*</span>
                            </label>
                            <textarea id="replyBody" wire:model="replyBody" rows="5"
                                      class="form-control @error('replyBody') is-invalid @enderror"
                                      placeholder="{{ $replyMode === 'internal' ? 'یادداشت خود برای سایر کارشناسان را بنویسید...' : 'پاسخ خود به کاربر را بنویسید...' }}"></textarea>
                            @error('replyBody') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="row g-3 align-items-start mb-3">
                            <div class="col-md-{{ $replyMode === 'internal' ? '12' : '7' }}">
                                <label class="form-label">فایل پیوست (اختیاری)</label>
                                <label for="replyAttachments" class="ticket-upload-zone">
                                    <span class="ticket-upload-icon" wire:ignore><i data-feather="paperclip"></i></span>
                                    <div class="min-w-0">
                                        <div class="fw-medium small">انتخاب فایل‌های پیوست</div>
                                        <div class="text-muted" style="font-size: 12px;">حداکثر ۵ فایل، هر فایل تا ۵ مگابایت</div>
                                    </div>
                                    <input type="file" id="replyAttachments" wire:model="attachments" multiple class="d-none">
                                </label>
                                @error('attachments') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                @error('attachments.*') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>

                            @if ($replyMode === 'reply')
                                <div class="col-md-5">
                                    <label for="replyStatus" class="form-label">وضعیت پس از ارسال پاسخ</label>
                                    <select id="replyStatus" wire:model="replyStatus" class="form-select">
                                        @foreach (\App\Models\Ticket::STATUSES as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>

                        <div wire:loading wire:target="attachments" class="small text-primary mb-2">
                            در حال بارگذاری فایل‌ها...
                        </div>

                        @if ($attachments)
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                @foreach ($attachments as $index => $file)
                                    <span class="ticket-file-chip">
                                        <span class="ticket-file-chip-name">{{ $file->getClientOriginalName() }}</span>
                                        <button type="button" class="btn-close flex-shrink-0" style="font-size: 9px;"
                                                wire:click="removeAttachment({{ $index }})" aria-label="حذف فایل"></button>
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        <button type="submit"
                                @class(['btn btn-icon-text', 'btn-hamin-accent' => $replyMode === 'internal', 'btn-primary' => $replyMode !== 'internal'])
                                wire:loading.attr="disabled" wire:target="sendReply,attachments">
                            <span wire:ignore><i class="btn-icon-prepend" data-feather="send"></i></span>
                            <span wire:loading.remove wire:target="sendReply">
                                {{ $replyMode === 'internal' ? 'ثبت یادداشت داخلی' : 'ارسال پاسخ' }}
                            </span>
                            <span wire:loading wire:target="sendReply">در حال ارسال...</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4 min-w-0">
            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title mb-3">اطلاعات کاربر</h6>
                    @if ($ticket->user)
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <div class="ticket-msg-avatar">
                                {{ mb_substr(trim($ticket->user->first_name.' '.$ticket->user->last_name) ?: $ticket->user->username, 0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate">
                                    {{ trim($ticket->user->first_name.' '.$ticket->user->last_name) ?: $ticket->user->username }}
                                </div>
                                @if ($ticket->user->mobile)
                                    <div class="small text-muted" dir="ltr">{{ $ticket->user->mobile }}</div>
                                @endif
                                @if ($ticket->user->email)
                                    <div class="small text-muted text-truncate" dir="ltr">{{ $ticket->user->email }}</div>
                                @endif
                            </div>
                        </div>

                        @can('edit-users')
                            <a href="{{ route('users.edit', ['user' => $ticket->user]) }}" class="btn btn-sm btn-outline-primary w-100">
                                مشاهده پروفایل کاربر
                            </a>
                        @endcan
                    @else
                        <div class="text-muted small">کاربر حذف شده است.</div>
                    @endif
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <h6 class="card-title mb-3">تنظیمات درخواست</h6>

                    <form wire:submit="updateSettings" novalidate>
                        <div class="mb-3">
                            <label for="metaStatus" class="form-label">وضعیت</label>
                            <select id="metaStatus" wire:model="status" class="form-select">
                                @foreach (\App\Models\Ticket::STATUSES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="metaPriority" class="form-label">اولویت</label>
                            <select id="metaPriority" wire:model="priority" class="form-select">
                                @foreach (\App\Models\Ticket::PRIORITIES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($this->canManageAllTickets() || $this->departments->count() > 1)
                            <div class="mb-3">
                                <label for="metaDepartment" class="form-label">بخش پشتیبانی</label>
                                <select id="metaDepartment" wire:model="department_id" class="form-select">
                                    @can('manage-tickets')
                                        <option value="">— بدون بخش —</option>
                                    @endcan
                                    @foreach ($this->departments as $department)
                                        <option value="{{ $department->id }}">{{ $department->name }}{{ $department->is_active ? '' : ' (غیرفعال)' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled" wire:target="updateSettings">
                            ذخیره تغییرات
                        </button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h6 class="card-title mb-3">جزئیات و تاریخچه</h6>
                    <ul class="list-unstyled preview-meta mb-3 small">
                        <li>
                            <span>پاسخ‌دهنده پشتیبانی</span>
                            <span>{{ $latestResponderName ?? 'هنوز پاسخی ثبت نشده' }}</span>
                        </li>
                        <li>
                            <span>تاریخ ثبت</span>
                            <bdi>{{ jdate($ticket->created_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi>
                        </li>
                        @if ($ticket->last_reply_at)
                            <li>
                                <span>آخرین فعالیت</span>
                                <bdi>{{ jdate($ticket->last_reply_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi>
                            </li>
                        @endif
                        @if ($ticket->closed_at)
                            <li>
                                <span>تاریخ بسته شدن</span>
                                <bdi>{{ jdate($ticket->closed_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi>
                            </li>
                        @endif
                    </ul>

                    @can('manage-tickets')
                        <button type="button" class="btn btn-outline-danger btn-sm w-100"
                                x-on:click="confirmDelete(() => $wire.deleteTicket(), @js('درخواست «'.$ticket->ticket_number.'» حذف خواهد شد.'))">
                            حذف درخواست
                        </button>
                    @endcan
                </div>
            </div>
        </div>
    </div>
</div>
