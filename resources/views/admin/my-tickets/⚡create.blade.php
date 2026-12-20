<?php

use App\Models\Ticket;
use App\Models\TicketDepartment;
use App\Models\User;
use App\Services\AmootService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin'), Title('ثبت درخواست جدید')] class extends Component
{
    use WithFileUploads;

    public string $subject = '';

    public string $department_id = '';

    public string $priority = 'normal';

    public string $body = '';

    /** @var array<int, mixed> */
    public array $attachments = [];

    public function mount(): void
    {
        abort_if(auth()->user()->can('manage-tickets'), 403);
    }

    #[Computed]
    public function departments()
    {
        return TicketDepartment::query()->active()->ordered()->get(['id', 'name', 'description']);
    }

    public function removeAttachment(int $index): void
    {
        if (isset($this->attachments[$index])) {
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    protected function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:3', 'max:255'],
            'department_id' => ['required', Rule::exists('ticket_departments', 'id')->where('is_active', true)],
            'priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'body' => ['required', 'string', 'min:5', 'max:10000'],
            'attachments' => ['array', 'max:'.Ticket::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'max:'.Ticket::MAX_ATTACHMENT_KB, 'mimes:'.Ticket::ALLOWED_ATTACHMENT_MIMES],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'department_id.required' => 'بخش مربوطه را انتخاب کنید.',
            'min' => ':attribute نباید کمتر از :min کاراکتر باشد.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'exists' => ':attribute انتخاب شده معتبر نیست.',
            'in' => ':attribute انتخاب شده معتبر نیست.',
            'attachments.max' => 'حداکثر '.Ticket::MAX_ATTACHMENTS.' فایل می‌توان پیوست کرد.',
            'attachments.*.max' => 'حجم هر فایل پیوست نباید بیشتر از ۵ مگابایت باشد.',
            'attachments.*.mimes' => 'فرمت فایل مجاز نیست (فرمت‌های مجاز: تصویر، PDF، ZIP، Word و TXT).',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'subject' => 'موضوع پیام',
            'department_id' => 'بخش مربوطه',
            'priority' => 'اولویت',
            'body' => 'متن پیام',
            'attachments' => 'فایل پیوست',
        ];
    }

    public function save(AmootService $amoot)
    {
        abort_if(auth()->user()->can('manage-tickets'), 403);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        try {
            $ticket = DB::transaction(function (): Ticket {
                $now = now();

                $ticket = Ticket::create([
                    'user_id' => auth()->id(),
                    'department_id' => (int) $this->department_id,
                    'subject' => trim($this->subject),
                    'status' => 'open',
                    'priority' => $this->priority,
                    'last_reply_at' => $now,
                    'last_reply_by' => auth()->id(),
                ]);

                $message = $ticket->messages()->create([
                    'user_id' => auth()->id(),
                    'body' => trim($this->body),
                    'is_staff' => false,
                    'is_internal' => false,
                ]);

                if (! empty($this->attachments)) {
                    $message->storeAttachments($this->attachments);
                }

                return $ticket;
            });
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ثبت درخواست با خطا مواجه شد. دوباره تلاش کنید.');

            return null;
        }

        $responderMobile = TicketDepartment::with('responder:id,mobile')
            ->find($ticket->department_id)
            ?->responder
            ?->mobile;

        $adminMobiles = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->whereNotNull('mobile')
            ->pluck('mobile')
            ->all();

        $amoot->sendNewTicketNotification([$responderMobile, ...$adminMobiles], $ticket->subject);

        session()->flash('success', 'درخواست شما با شماره '.$ticket->ticket_number.' ثبت شد.');

        return $this->redirectRoute('my-tickets.show', ['ticket' => $ticket]);
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0">ثبت درخواست جدید</h5>

        <a href="{{ route('my-tickets.index') }}" class="btn btn-outline-secondary btn-icon-text">
            <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
            بازگشت به لیست درخواست ها
        </a>
    </div>

    <form wire:submit="save" novalidate>
        <div class="card mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-12 mb-3">
                        <label for="subject" class="form-label">موضوع <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" wire:ignore><i data-feather="edit-3"></i></span>
                            <input type="text" id="subject" wire:model="subject"
                                   class="form-control @error('subject') is-invalid @enderror"
                                   placeholder="موضوع درخواست یا سوال خود را وارد کنید">
                            @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="department_id" class="form-label">بخش مربوطه <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" wire:ignore><i data-feather="headphones"></i></span>
                            <select id="department_id" wire:model="department_id"
                                    class="form-select @error('department_id') is-invalid @enderror">
                                <option value="">— انتخاب بخش مربوطه —</option>
                                @foreach ($this->departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                            @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        @if ($this->departments->isEmpty())
                            <div class="form-text text-danger">در حال حاضر بخش پشتیبانی فعالی برای انتخاب وجود ندارد.</div>
                        @endif
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="priority" class="form-label">اولویت <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" wire:ignore><i data-feather="flag"></i></span>
                            <select id="priority" wire:model="priority"
                                    class="form-select @error('priority') is-invalid @enderror">
                                @foreach (\App\Models\Ticket::PRIORITIES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('priority') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="col-12 mb-3">
                        <label for="body" class="form-label">متن پیام <span class="text-danger">*</span></label>
                        <textarea id="body" wire:model="body" rows="6"
                                  class="form-control @error('body') is-invalid @enderror"
                                  placeholder="شرح کامل درخواست یا مشکل خود را بنویسید..."></textarea>
                        @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12 mb-2">
                        <label class="form-label">فایل پیوست (اختیاری)</label>
                        <label for="attachments" class="ticket-upload-zone">
                            <span class="ticket-upload-icon" wire:ignore><i data-feather="paperclip"></i></span>
                            <div class="min-w-0">
                                <div class="fw-medium small">انتخاب فایل پیوست</div>
                                <div class="text-muted" style="font-size: 12px;">حداکثر ۵ فایل و هر فایل تا ۵ مگابایت (تصویر، PDF، ZIP، Word، TXT)</div>
                            </div>
                            <input type="file" id="attachments" wire:model="attachments" multiple class="d-none">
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
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="submit" class="btn btn-primary btn-icon-text" wire:loading.attr="disabled" wire:target="save,attachments">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="send"></i></span>
                <span wire:loading.remove wire:target="save">ارسال پیام</span>
                <span wire:loading wire:target="save">در حال ارسال...</span>
            </button>
            <a href="{{ route('my-tickets.index') }}" class="btn btn-outline-secondary">انصراف</a>
        </div>
    </form>
</div>
