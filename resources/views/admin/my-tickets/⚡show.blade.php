<?php

use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public Ticket $ticket;

    public string $replyBody = '';

    /** @var array<int, mixed> */
    public array $attachments = [];

    public function mount(Ticket $ticket)
    {
        if (auth()->user()->can('manage-tickets')) {
            return $this->redirectRoute('tickets.show', ['ticket' => $ticket]);
        }

        abort_unless($ticket->user_id === auth()->id(), 403);

        $this->ticket = $ticket->load('department');

        return null;
    }

    #[Computed]
    public function ticketMessages()
    {
        return $this->ticket->publicMessages()
            ->with(['user:id,first_name,last_name,username', 'attachments'])
            ->get();
    }

    public function removeAttachment(int $index): void
    {
        if (isset($this->attachments[$index])) {
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    public function sendReply(): void
    {
        abort_unless($this->ticket->user_id === auth()->id(), 403);

        if ($this->ticket->isClosed()) {
            $this->dispatch('notify', type: 'error', message: 'این درخواست بسته شده است و امکان ارسال پاسخ جدید وجود ندارد.');

            return;
        }

        try {
            $this->validate(
                [
                    'replyBody' => ['required', 'string', 'min:2', 'max:10000'],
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
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        DB::transaction(function (): void {
            $message = $this->ticket->messages()->create([
                'user_id' => auth()->id(),
                'body' => trim($this->replyBody),
                'is_staff' => false,
                'is_internal' => false,
            ]);

            if (! empty($this->attachments)) {
                $message->storeAttachments($this->attachments);
            }

            $this->ticket->update([
                'status' => 'open',
                'last_reply_at' => now(),
                'last_reply_by' => auth()->id(),
            ]);
        });

        $this->reset('replyBody', 'attachments');
        $this->resetValidation();
        $this->ticket->refresh();
        unset($this->ticketMessages);

        $this->dispatch('notify', type: 'success', message: 'پاسخ شما با موفقیت ارسال شد.');
    }

    public function closeTicket(): void
    {
        abort_unless($this->ticket->user_id === auth()->id(), 403);

        if ($this->ticket->isClosed()) {
            return;
        }

        $this->ticket->update([
            'status' => 'closed',
            'closed_at' => now(),
            'closed_by' => auth()->id(),
        ]);

        $this->ticket->refresh();
        $this->dispatch('notify', type: 'success', message: 'درخواست بسته شد.');
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-3">
        <div class="min-w-0">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <span class="ticket-code">{{ $ticket->ticket_number }}</span>
                <span class="{{ $ticket->statusBadgeClass() }}"> وضعیت : {{ $ticket->statusLabel() }}  </span>
                <span class="{{ $ticket->priorityBadgeClass() }}">اولویت : {{ $ticket->priorityLabel() }} </span>
                @if ($ticket->department)
                    <span class="ticket-tag ticket-dept-tag">بخش : {{ $ticket->department->name }}</span>
                @endif
            </div>
            <h5 class="mb-0 ticket-subject-title">{{ $ticket->subject }}</h5>
        </div>

        <div class="ticket-header-actions d-flex gap-2 flex-wrap">
            @if (! $ticket->isClosed())
                <button type="button" class="btn btn-ticket-close btn-icon-text"
                        x-on:click="confirmAction(() => $wire.closeTicket(), 'آیا از بستن این درخواست مطمئن هستید؟', 'پس از بستن درخواست، امکان ارسال پیام جدید در آن وجود نخواهد داشت.', 'بله، بسته شود')">
                    <span wire:ignore><i class="btn-icon-prepend" data-feather="x-circle"></i></span>
                    بستن درخواست
                </button>
            @endif

            <a href="{{ route('my-tickets.index') }}" class="btn btn-outline-secondary btn-icon-text">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
                بازگشت به لیست پیام‌ها
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h6 class="card-title mb-3">گفتگو ({{ $this->ticketMessages->count() }})</h6>

            <div class="ticket-thread">
                @forelse ($this->ticketMessages as $message)
                    @php
                        $authorName = $message->is_staff
                            ? ($message->user ? (trim($message->user->first_name.' '.$message->user->last_name) ?: 'پشتیبانی') : 'پشتیبانی')
                            : 'شما';
                    @endphp
                    <div wire:key="my-ticket-message-{{ $message->id }}"
                         @class([
                             'ticket-msg',
                             'ticket-msg-staff' => $message->is_staff,
                             'ticket-msg-user' => ! $message->is_staff,
                         ])>
                        <div class="d-flex align-items-center gap-2 mb-2 min-w-0">
                            <div class="ticket-msg-avatar">{{ mb_substr($authorName, 0, 1) }}</div>
                            <div class="min-w-0">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <strong class="text-truncate">{{ $authorName }}</strong>
                                    @if ($message->is_staff)
                                        <span class="ticket-tag ticket-role-staff">پشتیبانی</span>
                                    @endif
                                </div>
                                <small class="text-muted" dir="ltr">
                                    {{ jdate($message->created_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}
                                </small>
                            </div>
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
                    <div class="text-center text-muted py-4">پیامی ثبت نشده است.</div>
                @endforelse
            </div>
        </div>
    </div>

    @if ($ticket->isClosed())
        <div class="card">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="text-muted">این درخواست بسته شده است. اگر موضوع جدیدی دارید می‌توانید درخواست جدید ثبت کنید.</div>
                <a href="{{ route('my-tickets.create') }}" class="btn btn-primary btn-sm">ثبت درخواست جدید</a>
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-body">
                <h6 class="card-title mb-3">ارسال پاسخ جدید</h6>

                <form wire:submit="sendReply" novalidate>
                    <div class="mb-3">
                        <label for="replyBody" class="form-label">متن پیام <span class="text-danger">*</span></label>
                        <textarea id="replyBody" wire:model="replyBody" rows="4"
                                  class="form-control @error('replyBody') is-invalid @enderror"
                                  placeholder="پاسخ یا توضیحات تکمیلی خود را بنویسید..."></textarea>
                        @error('replyBody') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">فایل پیوست (اختیاری)</label>
                        <label for="replyAttachments" class="ticket-upload-zone">
                            <span class="ticket-upload-icon" wire:ignore><i data-feather="paperclip"></i></span>
                            <div class="min-w-0">
                                <div class="fw-medium small">انتخاب فایل پیوست</div>
                                <div class="text-muted" style="font-size: 12px;">حداکثر ۵ فایل، هر فایل تا ۵ مگابایت (تصویر، PDF، ZIP، Word، TXT)</div>
                            </div>
                            <input type="file" id="replyAttachments" wire:model="attachments" multiple class="d-none">
                        </label>
                        @error('attachments') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        @error('attachments.*') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror

                        <div wire:loading wire:target="attachments" class="small text-primary mt-2">
                            در حال بارگذاری فایل‌ها...
                        </div>

                        @if ($attachments)
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                @foreach ($attachments as $index => $file)
                                    <span class="ticket-file-chip">
                                        <span class="ticket-file-chip-name">{{ $file->getClientOriginalName() }}</span>
                                        <button type="button" class="btn-close flex-shrink-0" style="font-size: 9px;"
                                                wire:click="removeAttachment({{ $index }})" aria-label="حذف فایل"></button>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <button type="submit" class="btn btn-primary btn-icon-text" wire:loading.attr="disabled" wire:target="sendReply,attachments">
                        <span wire:ignore><i class="btn-icon-prepend" data-feather="send"></i></span>
                        <span wire:loading.remove wire:target="sendReply">ارسال پاسخ</span>
                        <span wire:loading wire:target="sendReply">در حال ارسال...</span>
                    </button>
                </form>
            </div>
        </div>
    @endif
</div>
