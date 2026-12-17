<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\OtpException;
use App\Services\OtpService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

// ورود پیامکی داخل پنجره‌ی دانلود (بدون تغییر صفحه)
new class extends Component
{
    public string $mobile = '';
    public string $code = '';
    public bool $done = false;

    public int $step = 1;
    public int $resendCount = 0;

    public function sendCode(OtpService $otp): void
    {
        $this->step = 1;
        $this->resetErrorBag();
        $this->mobile = User::normalizeMobile(trim($this->mobile));

        if (! preg_match('/^09\d{9}$/', $this->mobile)) {
            $this->addError('mobile', 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.');

            return;
        }

        if (! User::where('mobile', $this->mobile)->exists()) {
            $this->addError('mobile', 'با این شماره موبایل ثبت‌نام نشده است. ابتدا عضو شوید.');

            return;
        }

        try {
            $otp->send($this->mobile, 'login');
        } catch (OtpException $e) {
            $this->addError('mobile', $e->getMessage());

            return;
        }

        $this->code = '';
        $this->step = 2;
        $this->resendCount++;
    }

    public function resend(OtpService $otp): void
    {
        if ($this->step !== 2) {
            return;
        }

        $this->resetErrorBag();

        try {
            $otp->send($this->mobile, 'login');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $this->code = '';
        $this->resendCount++;
    }

    public function editMobile(): void
    {
        $this->step = 1;
        $this->code = '';
        $this->resetErrorBag();
    }

    public function login(OtpService $otp): void
    {
        if ($this->step !== 2) {
            $this->sendCode($otp);

            return;
        }

        $this->resetErrorBag();
        $this->mobile = User::normalizeMobile(trim($this->mobile));

        if (trim($this->code) === '') {
            $this->addError('code', 'کد تأیید را وارد کنید.');

            return;
        }

        try {
            $otp->verify($this->mobile, 'login', $this->code);
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $user = User::where('mobile', $this->mobile)->first();

        if (! $user) {
            $this->addError('code', 'با این شماره موبایل ثبت‌نام نشده است.');

            return;
        }

        if (Setting::maintenance() && ! $user->canBypassMaintenance()) {
            $this->addError('code', 'سایت در حال توسعه است؛ در این مدت فقط مدیران و نویسندگان می‌توانند وارد شوند.');

            return;
        }

        if (! $user->mobile_verified_at) {
            $user->forceFill(['mobile_verified_at' => now()])->save();
        }

        Auth::login($user);
        session()->regenerate();

        $this->done = true;

        // توکن CSRF بعد از ورود عوض می‌شود و باید در صفحه به‌روز شود
        $this->dispatch('download-login-success', token: csrf_token());
    }
};
?>

<div>
    @if ($done)
        <div class="alert alert-success">با موفقیت وارد شدید. دریافت فایل شروع می‌شود.</div>
    @else
        <form wire:submit="login" novalidate>
            @if ($step === 1)
                <div class="field" wire:key="dl-step-1">
                    <label for="dl-mobile">شماره موبایل</label>
                    <input type="tel" id="dl-mobile" wire:model="mobile" dir="ltr" inputmode="numeric" autocomplete="tel" maxlength="14"
                           class="input input-ltr @error('mobile') is-invalid @enderror" placeholder="09123456789">
                    @error('mobile') <div class="error">{{ $message }}</div> @enderror
                </div>

                <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="login">دریافت کد ورود</span>
                    <span wire:loading wire:target="login">در حال ارسال پیامک...</span>
                </button>

                @unless (\App\Models\Setting::maintenance())
                    <p class="auth-switch">حساب کاربری ندارید؟ <a href="{{ route('register') }}">عضو شوید</a></p>
                @endunless
            @else
                <div class="field" wire:key="dl-step-2">
                    <label for="dl-code">کد ارسال‌شده به <span dir="ltr">{{ $mobile }}</span></label>
                    <input type="text" id="dl-code" wire:model="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="8"
                           class="input input-ltr @error('code') is-invalid @enderror" placeholder="12345">
                    @error('code') <div class="error">{{ $message }}</div> @enderror
                </div>

                <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="login">ورود و دریافت</span>
                    <span wire:loading wire:target="login">در حال ورود...</span>
                </button>

                <div wire:key="dl-resend-{{ $resendCount }}"
                     x-data="{ s: {{ \App\Services\OtpService::COOLDOWN }} }"
                     x-init="setInterval(() => { if (s > 0) s-- }, 1000)">
                    <p class="auth-switch" x-show="s > 0">ارسال دوباره‌ی کد تا <span x-text="s"></span> ثانیه دیگر</p>
                    <p class="auth-switch" x-show="s <= 0" x-cloak>
                        <a href="#" wire:click.prevent="resend">ارسال دوباره‌ی کد</a>
                    </p>
                    <p class="auth-switch"><a href="#" wire:click.prevent="editMobile">ویرایش شماره</a></p>
                </div>
            @endif
        </form>
    @endif
</div>
