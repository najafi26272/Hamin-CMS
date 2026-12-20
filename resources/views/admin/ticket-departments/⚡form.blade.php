<?php

use App\Models\TicketDepartment;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component
{
    public ?TicketDepartment $department = null;

    public string $name = '';

    public string $responderSearch = '';

    public string $responder_id = '';

    public string $description = '';

    public bool $is_active = true;

    public function mount(TicketDepartment $department): void
    {
        if (! $department->exists) {
            return;
        }

        $this->department = $department;
        $this->name = $department->name;
        $this->responder_id = (string) ($department->responder_id ?? '');
        $this->description = $department->description ?? '';
        $this->is_active = (bool) $department->is_active;
    }

    #[Computed]
    public function users()
    {
        $term = trim($this->responderSearch);
        $selectedId = $this->responder_id !== '' ? (int) $this->responder_id : null;

        $users = User::query()
            ->when($term !== '', function ($q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';

                $q->where(fn ($w) => $w->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('username', 'like', $like));
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(60)
            ->get(['id', 'first_name', 'last_name', 'mobile', 'username']);

        if ($selectedId && ! $users->contains('id', $selectedId)) {
            $selectedUser = User::find($selectedId, ['id', 'first_name', 'last_name', 'mobile', 'username']);
            if ($selectedUser) {
                $users->prepend($selectedUser);
            }
        }

        return $users;
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:190',
                Rule::unique('ticket_departments', 'name')->ignore($this->department?->id),
            ],
            'responder_id' => ['nullable', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'unique' => 'این :attribute قبلا ثبت شده است.',
            'exists' => ':attribute انتخاب شده معتبر نیست.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'نام بخش پشتیبانی',
            'responder_id' => 'مسئول پاسخگو',
            'description' => 'توضیحات',
        ];
    }

    public function save()
    {
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $data = [
            'name' => trim($this->name),
            'responder_id' => $this->responder_id !== '' ? (int) $this->responder_id : null,
            'description' => trim($this->description) ?: null,
            'is_active' => $this->is_active,
        ];

        try {
            if ($this->department) {
                $this->department->update($data);
                $message = 'بخش پشتیبانی با موفقیت ویرایش شد.';
            } else {
                TicketDepartment::create($data);
                $message = 'بخش پشتیبانی جدید با موفقیت ثبت شد.';
            }
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره اطلاعات با خطا مواجه شد. دوباره تلاش کنید.');

            return null;
        }

        session()->flash('success', $message);

        return $this->redirectRoute('ticket-departments.index');
    }
};
?>

<div class="ticket-page">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="mb-0 ticket-subject-title">{{ $department ? 'ویرایش بخش پشتیبانی: '.$department->name : 'ثبت بخش پشتیبانی جدید' }}</h5>

        <a href="{{ route('ticket-departments.index') }}" class="btn btn-outline-secondary btn-icon-text">
            <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
            بازگشت به لیست
        </a>
    </div>

    <form wire:submit="save" novalidate>
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="card-title mb-4">اطلاعات بخش پشتیبانی</h6>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="name" class="form-label">نام بخش <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text" wire:ignore><i data-feather="folder"></i></span>
                            <input type="text" id="name" wire:model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   placeholder="مثلا: پشتیبانی فنی">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="responder_id" class="form-label">مسئول پاسخگو</label>
                        <input type="text" wire:model.live.debounce.300ms="responderSearch"
                               class="form-control form-control-sm mb-2"
                               placeholder="جستجوی نام، نام کاربری یا شماره موبایل مسئول...">
                        <div class="input-group has-validation">
                            <span class="input-group-text" wire:ignore><i data-feather="user-check"></i></span>
                            <select id="responder_id" wire:model="responder_id"
                                    class="form-select @error('responder_id') is-invalid @enderror">
                                <option value="">— تعیین نشده —</option>
                                @foreach ($this->users as $user)
                                    <option value="{{ $user->id }}">
                                        {{ trim($user->first_name.' '.$user->last_name) ?: $user->username }}
                                        @if ($user->mobile) ({{ $user->mobile }}) @endif
                                    </option>
                                @endforeach
                            </select>
                            @error('responder_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-text">مسئول انتخاب‌شده فقط پیام‌های همین بخش را مشاهده و پاسخ‌گویی می‌کند.</div>
                    </div>

                    <div class="col-12 mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" wire:model="is_active">
                            <label class="form-check-label" for="is_active">این بخش برای انتخاب کاربران فعال باشد</label>
                        </div>
                    </div>

                    <div class="col-12 mb-3">
                        <label for="description" class="form-label">توضیحات</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text align-items-start pt-2" wire:ignore><i data-feather="file-text"></i></span>
                            <textarea id="description" wire:model="description" rows="4"
                                      class="form-control @error('description') is-invalid @enderror"
                                      placeholder="توضیح کوتاه برای راهنمایی کاربران هنگام انتخاب این بخش"></textarea>
                            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="submit" class="btn btn-primary btn-icon-text" wire:loading.attr="disabled" wire:target="save">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="save"></i></span>
                <span wire:loading.remove wire:target="save">{{ $department ? 'ذخیره تغییرات' : 'ثبت بخش پشتیبانی' }}</span>
                <span wire:loading wire:target="save">در حال ذخیره...</span>
            </button>
            <a href="{{ route('ticket-departments.index') }}" class="btn btn-outline-secondary">انصراف</a>
        </div>
    </form>
</div>
