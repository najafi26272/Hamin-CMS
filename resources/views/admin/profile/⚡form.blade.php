<?php

use App\Models\ArtSpecialty;
use App\Models\Provinces;
use App\Models\State;
use App\Models\User;
use App\Services\OtpException;
use App\Services\OtpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component {
    use WithFileUploads;

    // نام «هدف» کد پیامکی برای تغییر شماره (جدا از login)
    private const OTP_PURPOSE = 'change_mobile';

    public ?User $user = null;

    public string $first_name = '';
    public string $last_name = '';
    public ?string $birth_date = null; // مقدار میلادی Y-m-d
    public $avatar = null; // تصویر پروفایل جدید
    public string $phone = '';
    public string $mobile = ''; // شماره فعلی؛ فقط با کد تأیید قابل تغییر است
    public string $email = '';
    public string $username = '';
    public string $state_id = '';
    public string $city_id = '';
    public string $description = '';
    public string $virtual_space_number = '';
    public string $instagram_id = '';
    public string $education_degree = '';
    public array $art_specialty = [];

    // ---- تغییر شماره موبایل با کد تأیید ----
    public bool $showMobileModal = false;
    public string $newMobile = '';
    public string $mobileCode = '';

    #[Locked]
    public int $mobileStep = 1; // ۱) شماره جدید  ۲) کد تأیید

    #[Locked]
    public string $pendingMobile = ''; // شماره‌ای که کد برایش ارسال شده (فقط سمت سرور مقداردهی می‌شود)

    #[Locked]
    public int $mobileResendIn = 0;

    #[Locked]
    public int $mobileResendCount = 0;

    public function mount(): void
    {
        $this->user = auth()->user();

        abort_unless($this->user, 403);

        $this->first_name = $this->user->first_name ?? '';
        $this->last_name = $this->user->last_name ?? '';
        $this->birth_date = $this->user->birth_date?->format('Y-m-d');
        $this->phone = $this->user->phone ?? '';
        $this->mobile = $this->user->mobile ?? '';
        $this->email = $this->user->email ?? '';
        $this->username = $this->user->username ?? '';
        $this->description = $this->user->description ?? '';
        $this->state_id = (string)($this->user->state_id ?? '');
        $this->city_id = (string)($this->user->city_id ?? '');
        $this->virtual_space_number = $this->user->virtual_space_number ?? '';
        $this->instagram_id = $this->user->instagram_id ?? '';
        $this->education_degree = $this->user->education_degree ?? '';
        $this->art_specialty = $this->user->artSpecialties()
            ->pluck('art_specialties.id')
            ->map(fn($id) => (string)$id)
            ->all();

    }

    #[Computed]
    public function states()
    {
        return State::whereNull('parent_id')->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function cities()
    {
        if ($this->state_id === '') {
            return collect();
        }

        return State::where('parent_id', $this->state_id)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function isArtistProfile(): bool
    {
        return (bool) $this->user?->hasArtistProfileRole();
    }

    #[Computed]
    public function allSpecialties()
    {
        return ArtSpecialty::orderBy('name')->get(['id', 'name']);
    }

    protected function rules(): array
    {
        $isArtist = $this->isArtistProfile;
        $required = $isArtist ? 'required' : 'nullable';
        $persianRegex = 'regex:/^[اآبپتثجچحخدذرزژسشصضطظعغفقکگلمنوهیئءأإؤةۀكي\s\x{200C}]+$/u';

        // هنرمندی که از قبل تصویر دارد، مجبور نیست دوباره تصویر آپلود کند.
        $avatarRequired = $isArtist && ! $this->user?->avatar ? 'required' : 'nullable';

        $rules = [
            'first_name' => ['required', 'string', 'max:100', $persianRegex],
            'last_name' => ['required', 'string', 'max:100', $persianRegex],
            'birth_date' => [$required, 'date', 'before:today'],
            'avatar' => [$avatarRequired, 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'phone' => ['nullable', 'regex:/^0\d{10}$/'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user?->id)->whereNull('deleted_at')],
            'state_id' => [$required, Rule::exists('states', 'id')->whereNull('parent_id')],
            'city_id' => [$required, 'required_with:state_id', Rule::exists('states', 'id')->where('parent_id', $this->state_id)],
            'virtual_space_number' => [$required, 'regex:/^09\d{9}$/'],
            'education_degree' => [$required, Rule::in(User::EDUCATION_DEGREES)],
        ];

        if ($isArtist) {
            $rules['username'] = [
                'required',
                'string',
                'min:3',
                'max:50',
                'regex:/^[A-Za-z0-9_.]+$/',
                Rule::unique('users', 'username')->ignore($this->user?->id)->whereNull('deleted_at'),
            ];
            $rules['description'] = ['nullable', 'string', 'max:500'];
            $rules['instagram_id'] = ['required', 'max:30', 'regex:/^[A-Za-z0-9_.]+$/'];
            $rules['art_specialty'] = ['required', 'array', 'min:1'];
            $rules['art_specialty.*'] = ['integer', Rule::exists('art_specialties', 'id')];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'min' => ':attribute باید حداقل :min کاراکتر باشد.',
            'unique' => 'این :attribute قبلاً ثبت شده است.',
            'email' => 'فرمت :attribute صحیح نیست.',
            'regex' => 'فرمت :attribute صحیح نیست.',
            'exists' => ':attribute انتخاب‌شده معتبر نیست.',
            'in' => ':attribute انتخاب‌شده معتبر نیست.',
            'date' => ':attribute معتبر نیست.',
            'birth_date.before' => 'تاریخ تولد باید قبل از امروز باشد.',
            'avatar.image' => 'فایل انتخاب‌شده باید تصویر باشد.',
            'avatar.mimes' => 'فرمت تصویر باید jpg، png یا webp باشد.',
            'avatar.max' => 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.',
            'phone.regex' => 'شماره تماس ثابت باید ۱۱ رقم و همراه با کد شهر باشد (مثل ۰۲۱۱۲۳۴۵۶۷۸).',
            'virtual_space_number.regex' => 'شماره فضای مجازی باید ۱۱ رقم و با ۰۹ شروع شود.',
            'username.regex' => 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد، _ و . باشد.',
            'instagram_id.regex' => 'آیدی اینستاگرام فقط می‌تواند شامل حروف انگلیسی، عدد، _ و . باشد.',
            'city_id.required_with' => 'شهر محل سکونت را انتخاب کنید.',
            'avatar.required' => 'تصویر پروفایل را انتخاب کنید.',
            'state_id.required' => 'استان محل سکونت را انتخاب کنید.',
            'city_id.required' => 'شهر محل سکونت را انتخاب کنید.',
            'description.max' => 'توضیحات نمیتواند بیشتر از 500 کاراکتر باشد.',
            'first_name.regex' => 'نام باید فقط شامل حروف فارسی باشد.',
            'last_name.regex' => 'نام خانوادگی باید فقط شامل حروف فارسی باشد.',
            'education_degree.required' => 'مدرک تحصیلی را انتخاب کنید.',
            'art_specialty.required' => 'حداقل یک تخصص هنری انتخاب کنید.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'first_name' => 'نام',
            'last_name' => 'نام خانوادگی',
            'birth_date' => 'تاریخ تولد',
            'avatar' => 'تصویر پروفایل',
            'phone' => 'شماره تماس ثابت',
            'mobile' => 'شماره موبایل',
            'email' => 'پست الکترونیکی',
            'username' => 'نام کاربری',
            'state_id' => 'استان محل سکونت',
            'city_id' => 'شهر محل سکونت',
            'virtual_space_number' => 'شماره فضای مجازی',
            'instagram_id' => 'آیدی اینستاگرام',
            'education_degree' => 'مدرک تحصیلی',
            'art_specialty' => 'تخصص هنری',
            'art_specialty.*' => 'تخصص هنری',
            'description' => 'توضیحات',

        ];
    }

    public function updatedAvatar(): void
    {
        $this->validateOnly('avatar');
    }

    public function updatedStateId(): void
    {
        $this->city_id = '';
        $this->resetValidation('city_id');
    }

    // ------------------------------------------------------------
    // تغییر شماره موبایل
    // ------------------------------------------------------------

    public function openMobileModal(): void
    {
        abort_unless($this->user && auth()->id() === $this->user->id, 403);

        $this->resetMobileModal();
        $this->showMobileModal = true;
    }

    public function closeMobileModal(): void
    {
        $this->resetMobileModal();
    }

    // مرحله ۱: بررسی شماره جدید و ارسال کد به همان شماره
    public function sendMobileCode(OtpService $otp): void
    {
        abort_unless($this->user && auth()->id() === $this->user->id, 403);

        $this->resetErrorBag(['newMobile', 'mobileCode']);

        $new = User::normalizeMobile($this->toEnglishDigits(trim($this->newMobile)));
        $this->newMobile = $new;

        if ($new === '') {
            $this->addError('newMobile', 'شماره موبایل جدید را وارد کنید.');

            return;
        }

        if (!preg_match('/^09\d{9}$/', $new)) {
            $this->addError('newMobile', 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.');

            return;
        }

        if ($new === User::normalizeMobile((string)$this->user->mobile)) {
            $this->addError('newMobile', 'این شماره همان شماره فعلی شماست.');

            return;
        }

        if (User::where('mobile', $new)->where('id', '!=', $this->user->id)->exists()) {
            $this->addError('newMobile', 'این شماره موبایل قبلاً توسط کاربر دیگری ثبت شده است.');

            return;
        }

        try {
            $otp->send($new, self::OTP_PURPOSE);
        } catch (OtpException $e) {
            $this->addError('newMobile', $e->getMessage());

            return;
        }

        $this->pendingMobile = $new;
        $this->mobileCode = '';
        $this->mobileStep = 2;
        $this->startMobileTimer();
    }

    public function resendMobileCode(OtpService $otp): void
    {
        abort_unless($this->user && auth()->id() === $this->user->id, 403);

        if ($this->mobileStep !== 2 || $this->pendingMobile === '') {
            return;
        }

        $this->resetErrorBag(['mobileCode']);

        try {
            $otp->send($this->pendingMobile, self::OTP_PURPOSE);
        } catch (OtpException $e) {
            $this->addError('mobileCode', $e->getMessage());

            return;
        }

        $this->mobileCode = '';
        $this->startMobileTimer();
    }

    // برگشت به مرحله ۱ برای اصلاح شماره
    public function editNewMobile(): void
    {
        $this->mobileStep = 1;
        $this->pendingMobile = '';
        $this->mobileCode = '';
        $this->resetErrorBag(['newMobile', 'mobileCode']);
    }

    // مرحله ۲: بررسی کد و ثبت شماره جدید
    public function verifyMobileCode(OtpService $otp): void
    {
        abort_unless($this->user && auth()->id() === $this->user->id, 403);

        if ($this->mobileStep !== 2 || $this->pendingMobile === '') {
            return;
        }

        $this->resetErrorBag(['mobileCode']);

        $code = $this->toEnglishDigits(trim($this->mobileCode));

        if ($code === '') {
            $this->addError('mobileCode', 'کد تأیید را وارد کنید.');

            return;
        }

        try {
            $otp->verify($this->pendingMobile, self::OTP_PURPOSE, $code);
        } catch (OtpException $e) {
            $this->addError('mobileCode', $e->getMessage());

            return;
        }

        // ممکن است در فاصله‌ی ارسال کد تا تأیید، کاربر دیگری این شماره را گرفته باشد.
        if (User::where('mobile', $this->pendingMobile)->where('id', '!=', $this->user->id)->exists()) {
            $this->addError('mobileCode', 'این شماره موبایل قبلاً توسط کاربر دیگری ثبت شده است.');

            return;
        }

        try {
            DB::transaction(function (): void {
                User::purgeTrashedConflicts(mobile: $this->pendingMobile);

                $this->user->forceFill([
                    'mobile' => $this->pendingMobile,
                    'mobile_verified_at' => now(),
                ])->save();
            });
        } catch (\Throwable $e) {
            report($e);
            $this->addError('mobileCode', 'ثبت شماره جدید با خطا مواجه شد. دوباره تلاش کنید.');

            return;
        }

        $this->mobile = $this->pendingMobile;

        $this->resetMobileModal();
        $this->dispatch('notify', type: 'success', message: 'شماره موبایل با موفقیت تغییر کرد.');
    }

    private function startMobileTimer(): void
    {
        $this->mobileResendIn = OtpService::COOLDOWN;
        $this->mobileResendCount++;
    }

    private function resetMobileModal(): void
    {
        $this->showMobileModal = false;
        $this->mobileStep = 1;
        $this->newMobile = '';
        $this->mobileCode = '';
        $this->pendingMobile = '';
        $this->mobileResendIn = 0;
        $this->resetErrorBag(['newMobile', 'mobileCode']);
    }

    public function save()
    {
        abort_unless($this->user && auth()->id() === $this->user->id, 403);

        $isArtist = $this->isArtistProfile;

        // تبدیل اعداد فارسی/عربی به انگلیسی و حذف @ از ابتدای آیدی اینستاگرام
        foreach (['phone', 'virtual_space_number'] as $field) {
            $this->$field = $this->toEnglishDigits(trim($this->$field));
        }

        if ($isArtist) {
            $this->instagram_id = ltrim(trim($this->instagram_id), '@');
        }

        try {
            $validated = $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفاً خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $data = [
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'birth_date' => $validated['birth_date'] ?: null,
            'phone' => $this->phone ?: null,
            'email' => trim($this->email) ?: null,
            'state_id' => filled($this->state_id) ? (int) $this->state_id : null,
            'city_id' => filled($this->city_id) ? (int) $this->city_id : null,
            'virtual_space_number' => $this->virtual_space_number ?: null,
            'education_degree' => $this->education_degree ?: null,
        ];

        if ($isArtist) {
            $data['username'] = trim($validated['username']);
            $data['description'] = $this->description ?: null;
            $data['instagram_id'] = $this->instagram_id ?: null;
        }

        try {
            DB::transaction(function () use (&$data, $isArtist) {
                User::purgeTrashedConflicts(
                    email: $data['email'],
                    username: $data['username'] ?? null,
                );

                // تصویر جدید ذخیره و تصویر قبلی حذف می‌شود.
                if ($this->avatar) {
                    $newAvatarPath = $this->avatar->store('avatars', 'public');
                    $oldAvatarPath = $this->user->avatar;
                    $data['avatar'] = $newAvatarPath;
                }

                // mobile عمداً در این به‌روزرسانی قرار نگرفته است؛
                // تغییر شماره فقط از مسیر کد تأیید (verifyMobileCode) انجام می‌شود.
                $this->user->update($data);

                if ($isArtist) {
                    $this->user->artSpecialties()->sync($this->art_specialty);
                }

                if (! empty($newAvatarPath) && ! empty($oldAvatarPath)) {
                    Storage::disk('public')->delete($oldAvatarPath);
                }
            });
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره اطلاعات با خطا مواجه شد. دوباره تلاش کنید.');
            return null;
        }

        $this->dispatch('notify', type: 'success', message: 'اطلاعات پروفایل با موفقیت به‌روزرسانی شد.');

    }

    private function toEnglishDigits(string $value): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">ویرایش پروفایل</h5>
    </div>

    <form wire:submit="save" novalidate>
        <div class="row">
            <div class="col-lg-3 mb-3">
                <div class="card h-100">
                    <div class="card-body text-center">
                        <h6 class="card-title mb-4">تصویر پروفایل@if($this->isArtistProfile)
                                <span class="text-danger">*</span>
                            @endif</h6>

                        <div class="avatar-upload mx-auto mb-3">
                            @php
                                $avatarSrc = ($avatar && ! $errors->has('avatar'))
                                    ? 'data:' . $avatar->getMimeType() . ';base64,' . base64_encode($avatar->get())
                                    : ($user?->avatar_url ?? asset('assets/admin/images/faces/pro.png'));
                            @endphp

                            <img
                                style="border-radius: 50px; object-fit: cover;"
                                width="100"
                                height="100"
                                class="avatar-preview"
                                src="{{ $avatarSrc }}"
                                alt="تصویر پروفایل"
                            >

                            <div class="avatar-loading" wire:loading.flex wire:target="avatar">
                                <div class="spinner-border spinner-border-sm text-light" role="status"></div>
                            </div>

                            <label for="avatar" class="avatar-btn" title="انتخاب تصویر">
                                <i data-feather="camera"></i>
                            </label>
                            <input
                                type="file"
                                id="avatar"
                                wire:model="avatar"
                                accept="image/png,image/jpeg,image/webp"
                                class="d-none"
                            >
                        </div>

                        <p class="text-muted small mb-0">برای تغییر تصویر روی آیکون دوربین کلیک کنید. فرمت‌های مجاز:
                            jpg، png، webp؛ حداکثر حجم: ۲ مگابایت</p>

                        @error('avatar')
                        <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="col-lg-9">
                {{-- اطلاعات شخصی --}}
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-4">اطلاعات شخصی</h6>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="first_name" class="form-label">نام <span
                                        class="text-danger">*</span></label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="user"></i></span>
                                    <input type="text" id="first_name" wire:model="first_name"
                                           class="form-control @error('first_name') is-invalid @enderror"
                                           placeholder="نام">
                                    @error('first_name')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="last_name" class="form-label">نام خانوادگی <span
                                        class="text-danger">*</span></label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="user"></i></span>
                                    <input type="text" id="last_name" wire:model="last_name"
                                           class="form-control @error('last_name') is-invalid @enderror"
                                           placeholder="نام خانوادگی">
                                    @error('last_name')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="birth_date_picker" class="form-label">تاریخ تولد@if($this->isArtistProfile)
                                        <span class="text-danger">*</span>
                                    @endif</label>
                                <div class="input-group" wire:ignore>
                                    <span class="input-group-text"><i data-feather="calendar"></i></span>
                                    <input type="text" id="birth_date_picker" class="form-control bg-body"
                                           placeholder="انتخاب از تقویم" readonly autocomplete="off">
                                    <button type="button" id="birth_date_clear" class="btn btn-outline-secondary"
                                            title="پاک کردن تاریخ">
                                        <i data-feather="x"></i>
                                    </button>
                                </div>
                                @error('birth_date')
                                <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="education_degree" class="form-label">مدرک تحصیلی@if($this->isArtistProfile)
                                        <span class="text-danger">*</span>
                                    @endif</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="award"></i></span>
                                    <select id="education_degree" wire:model="education_degree"
                                            class="form-select @error('education_degree') is-invalid @enderror">
                                        <option value="">انتخاب کنید</option>
                                        @foreach (\App\Models\User::EDUCATION_DEGREES as $degree)
                                            <option value="{{ $degree }}">{{ $degree }}</option>
                                        @endforeach
                                    </select>
                                    @error('education_degree')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="state_id" class="form-label">استان محل سکونت @if($this->isArtistProfile)
                                        <span class="text-danger">*</span>
                                    @endif</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="map"></i></span>
                                    <select id="state_id" wire:model.live="state_id"
                                            class="form-select @error('state_id') is-invalid @enderror">
                                        <option value="">انتخاب کنید</option>
                                        @foreach ($this->states as $state)
                                            <option value="{{ $state->id }}">{{ $state->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('state_id')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="city_id" class="form-label">شهر محل سکونت @if($this->isArtistProfile)
                                        <span class="text-danger">*</span>
                                    @endif</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="map-pin"></i></span>
                                    <select id="city_id" wire:key="city-select-{{ $state_id }}" wire:model="city_id"
                                            class="form-select @error('city_id') is-invalid @enderror" @disabled($state_id === '')>
                                        <option
                                            value="">{{ $state_id === '' ? 'ابتدا استان را انتخاب کنید' : 'انتخاب کنید' }}</option>
                                        @foreach ($this->cities as $city)
                                            <option value="{{ $city->id }}">{{ $city->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('city_id')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            @if($this->isArtistProfile)
                                <div class="col-md-6 mb-3">
                                    <label for="art_specialty" class="form-label">تخصص هنری <span class="text-danger">*</span></label>
                                    <div wire:ignore>
                                        <select id="art_specialty" class="form-select" multiple>
                                            @foreach ($this->allSpecialties as $specialty)
                                                <option value="{{ $specialty->id }}">{{ $specialty->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error('art_specialty')
                                    <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    @error('art_specialty.*')
                                    <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="description" class="form-label">توضیحات</label>
                                    <div class="input-group has-validation">
                                        <span class="input-group-text" wire:ignore><i data-feather="edit"></i></span>
                                        <textarea id="description" wire:model="description"
                                                  class="form-control @error('description') is-invalid @enderror"
                                                  placeholder="توضیحات"></textarea>
                                        @error('description')
                                        <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- اطلاعات تماس --}}
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-4">اطلاعات تماس</h6>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="mobile" class="form-label">شماره موبایل <span
                                        class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text" wire:ignore><i data-feather="smartphone"></i></span>
                                    <input type="text" id="mobile" value="{{ $mobile }}" readonly disabled dir="ltr"
                                           class="form-control text-start bg-light" aria-describedby="mobile_help">
                                    <button type="button" class="btn btn-outline-primary"
                                            wire:click="openMobileModal"
                                            wire:loading.attr="disabled" wire:target="openMobileModal">
                                        تغییر شماره
                                    </button>
                                </div>
                                <small id="mobile_help" class="text-muted">برای تغییر شماره، روی «تغییر شماره» بزنید؛
                                    کد تأیید به شماره جدید پیامک می‌شود.</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">شماره تماس (ثابت)</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="phone"></i></span>
                                    <input type="text" id="phone" wire:model="phone" dir="ltr" inputmode="numeric"
                                           maxlength="11"
                                           class="form-control text-start @error('phone') is-invalid @enderror"
                                           placeholder="02112345678">
                                    @error('phone')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label">پست الکترونیکی</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i data-feather="mail"></i></span>
                                    <input type="email" id="email" wire:model="email" dir="ltr"
                                           class="form-control text-start @error('email') is-invalid @enderror"
                                           placeholder="example@mail.com">
                                    @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="virtual_space_number" class="form-label">شماره فضای
                                    مجازی@if($this->isArtistProfile)
                                        <span class="text-danger">*</span>
                                    @endif</label>
                                <div class="input-group has-validation">
                                    <span class="input-group-text" wire:ignore><i
                                            data-feather="message-circle"></i></span>
                                    <input type="text" id="virtual_space_number" wire:model="virtual_space_number"
                                           dir="ltr" inputmode="numeric" maxlength="11"
                                           class="form-control text-start @error('virtual_space_number') is-invalid @enderror"
                                           placeholder="09123456789">
                                    @error('virtual_space_number')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            @if($this->isArtistProfile)
                                <div class="col-md-6 mb-3">
                                    <label for="instagram_id" class="form-label">آیدی اینستاگرام <span class="text-danger">*</span></label>
                                    <div class="input-group has-validation">
                                        <span class="input-group-text" wire:ignore><i data-feather="instagram"></i></span>
                                        <input type="text" id="instagram_id" wire:model="instagram_id" dir="ltr"
                                               class="form-control text-start @error('instagram_id') is-invalid @enderror"
                                               placeholder="username">
                                        @error('instagram_id')
                                        <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                @if($this->isArtistProfile)
                    <div class="card mb-3">
                        <div class="card-body">
                            <h6 class="card-title mb-4">اطلاعات پروفایل هنرمند</h6>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="username" class="form-label">
                                        نام کاربری (لینک صفحه اختصاصی)
                                        <span class="text-danger">*</span>
                                    </label>

                                    <div class="input-group has-validation">
                        <span class="input-group-text" wire:ignore>
                            <i data-feather="at-sign"></i>
                        </span>

                                        <input type="text" id="username" wire:model="username" dir="ltr"
                                               autocomplete="username"
                                               class="form-control text-start @error('username') is-invalid @enderror"
                                               placeholder="username">

                                        @error('username')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
                <div class="d-flex gap-2 mb-3">
                    <button type="submit" class="btn btn-primary btn-icon-text"
                            wire:loading.attr="disabled" wire:target="save, avatar">
                        <span wire:ignore><i class="btn-icon-prepend" data-feather="save"></i></span>
                        <span wire:loading.remove wire:target="save">ذخیره تغییرات</span>
                        <span wire:loading wire:target="save">در حال ذخیره...</span>
                    </button>
                </div>
            </div>
        </div>
    </form>

    {{-- باکس تغییر شماره موبایل (خارج از فرم اصلی تا فرم تو در تو نشود) --}}
    @if ($showMobileModal)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true"
             style="background: rgba(0, 0, 0, .5);" wire:key="mobile-modal"
             wire:keydown.escape.window="closeMobileModal">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h6 class="modal-title">تغییر شماره موبایل</h6>
                        <button type="button" class="btn-close ms-0 me-auto" aria-label="بستن"
                                wire:click="closeMobileModal"></button>
                    </div>

                    @if ($mobileStep === 1)
                        <form wire:submit="sendMobileCode" novalidate>
                            <div class="modal-body">
                                <p class="text-muted small">
                                    شماره موبایل جدید خود را وارد کنید. کد تأیید به همان شماره پیامک می‌شود.
                                </p>

                                <div class="mb-3">
                                    <label for="new_mobile" class="form-label">شماره موبایل جدید</label>
                                    <input type="tel" id="new_mobile" wire:model="newMobile" dir="ltr"
                                           inputmode="numeric" autocomplete="off" maxlength="14" autofocus
                                           class="form-control text-start @error('newMobile') is-invalid @enderror"
                                           placeholder="09123456789">
                                    @error('newMobile')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" wire:click="closeMobileModal">انصراف
                                </button>
                                <button type="submit" class="btn btn-primary"
                                        wire:loading.attr="disabled" wire:target="sendMobileCode">
                                    <span wire:loading.remove wire:target="sendMobileCode">ارسال کد تأیید</span>
                                    <span wire:loading wire:target="sendMobileCode">در حال ارسال پیامک...</span>
                                </button>
                            </div>
                        </form>
                    @else
                        <form wire:submit="verifyMobileCode" novalidate>
                            <div class="modal-body">
                                <p class="text-muted small">
                                    کد ارسال‌شده به شماره <span dir="ltr" class="fw-bold">{{ $pendingMobile }}</span>
                                    را وارد کنید.
                                </p>

                                <div class="mb-3">
                                    <label for="mobile_code" class="form-label">کد تأیید</label>
                                    <input type="text" id="mobile_code" wire:model="mobileCode" dir="ltr"
                                           inputmode="numeric" autocomplete="one-time-code" maxlength="8" autofocus
                                           class="form-control text-start @error('mobileCode') is-invalid @enderror"
                                           placeholder="12345">
                                    @error('mobileCode')
                                    <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div wire:key="mobile-resend-{{ $mobileResendCount }}"
                                     x-data="{ s: {{ $mobileResendIn }} }"
                                     x-init="setInterval(() => { if (s > 0) s-- }, 1000)">
                                    <p class="small text-muted mb-0" x-show="s > 0">
                                        ارسال دوباره‌ی کد تا <span x-text="s"></span> ثانیه دیگر
                                    </p>
                                    <p class="small mb-0" x-show="s <= 0" x-cloak>
                                        <a href="#" wire:click.prevent="resendMobileCode">ارسال دوباره‌ی کد</a>
                                        ·
                                        <a href="#" wire:click.prevent="editNewMobile">ویرایش شماره</a>
                                    </p>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" wire:click="closeMobileModal">انصراف
                                </button>
                                <button type="submit" class="btn btn-primary"
                                        wire:loading.attr="disabled" wire:target="verifyMobileCode">
                                    <span wire:loading.remove wire:target="verifyMobileCode">تأیید و تغییر شماره</span>
                                    <span wire:loading wire:target="verifyMobileCode">در حال بررسی...</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>

@script
<script>
    // تقویم شمسی؛ مقدار ذخیره‌شده و ارسالی به سرور میلادی است.
    const birthInput = $('#birth_date_picker');

    const toGregorian = (unix) => {
        const d = new Date(unix);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };

    const birthPicker = birthInput.persianDatepicker({
        initialValue: false,
        format: 'YYYY/MM/DD',
        autoClose: true,
        maxDate: new persianDate().valueOf(),
        toolbox: {calendarSwitch: {enabled: false}},
        onSelect: (unix) => $wire.birth_date = toGregorian(unix),
    });

    if ($wire.birth_date) {
        const [y, m, d] = $wire.birth_date.split('-');
        birthPicker.setDate(new Date(Number(y), Number(m) - 1, Number(d)).getTime());
    }

    $('#birth_date_clear').on('click', () => {
        birthInput.val('');
        $wire.birth_date = null;
    });

    const artSelect = $('#art_specialty');

    if (artSelect.length) {
        artSelect.select2({
            dir: 'rtl',
            width: '100%',
            placeholder: 'تخصص‌های هنری را انتخاب کنید',
            closeOnSelect: false,
            language: {noResults: () => 'موردی یافت نشد'},
        });

        artSelect.val($wire.art_specialty).trigger('change');
        artSelect.on('change', () => $wire.art_specialty = artSelect.val() ?? []);
    }
</script>
@endscript
