<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component
{
    public string $site_title = '';
    public string $site_description = '';
    public bool $maintenance_mode = false;
    public string $maintenance_message = '';

    public function mount(): void
    {
        $values = Setting::values();

        $this->site_title = Setting::siteTitle();
        $this->site_description = Setting::siteDescription();
        $this->maintenance_mode = Setting::maintenance();
        $this->maintenance_message = (string) ($values['maintenance_message'] ?? '');
    }

    protected function rules(): array
    {
        return [
            'site_title' => ['required', 'string', 'max:100'],
            'site_description' => ['nullable', 'string', 'max:300'],
            'maintenance_mode' => ['boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function messages(): array
    {
        return [
            'site_title.required' => 'عنوان سایت را وارد کنید.',
            'site_title.max' => 'عنوان سایت نباید بیشتر از ۱۰۰ کاراکتر باشد.',
            'site_description.max' => 'توضیحات نباید بیشتر از ۳۰۰ کاراکتر باشد.',
            'maintenance_message.max' => 'متن صفحه در حال توسعه نباید بیشتر از ۵۰۰ کاراکتر باشد.',
        ];
    }

    public function save(): void
    {
        if (Gate::denies('manage-settings')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای این عملیات را ندارید.');

            return;
        }

        $this->site_title = trim($this->site_title);
        $this->site_description = trim($this->site_description);
        $this->maintenance_message = trim($this->maintenance_message);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        try {
            Setting::set([
                'site_title' => $this->site_title,
                'site_description' => $this->site_description ?: null,
                'maintenance_mode' => $this->maintenance_mode,
                'maintenance_message' => $this->maintenance_message ?: null,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره با خطا مواجه شد. دوباره تلاش کنید.');

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'تنظیمات سایت ذخیره شد.');
    }
};
?>

@php
    $maintenanceActive = \App\Models\Setting::maintenance();
@endphp
<div>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h5 class="mb-1">تنظیمات سایت</h5>
            <p class="text-muted small mb-0">عنوان، توضیحات و حالت توسعه سایت</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('theme.index') }}" class="btn btn-outline-primary btn-sm">
                <i data-feather="layout" class="icon-sm me-1"></i> تنظیمات پوسته (لوگو و کپی‌رایت)
            </a>
            <a href="{{ route('site.home') }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i data-feather="external-link" class="icon-sm me-1"></i> مشاهده سایت
            </a>
        </div>
    </div>

    @if ($maintenanceActive)
        <div class="alert alert-warning d-flex align-items-center gap-2">
            <i data-feather="alert-triangle" class="icon-md flex-shrink-0"></i>
            <span>حالت توسعه فعال است. بازدیدکنندگان صفحه «در حال توسعه» را می‌بینند و فقط مدیر اصلی و نویسندگان می‌توانند وارد شوند.</span>
        </div>
    @endif

    <form wire:submit="save" novalidate>
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-body">
                        <h6 class="card-title mb-3">اطلاعات اصلی</h6>

                        <div class="mb-3">
                            <label for="site_title" class="form-label">عنوان اصلی سایت <span class="text-danger">*</span></label>
                            <input type="text" id="site_title" wire:model="site_title" maxlength="100"
                                   class="form-control @error('site_title') is-invalid @enderror">
                            @error('site_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">در عنوان تب مرورگر، پایین صفحه‌ها و نتایج جستجو نمایش داده می‌شود.</small>
                        </div>

                        <div class="mb-0">
                            <label for="site_description" class="form-label">توضیحات سایت</label>
                            <textarea id="site_description" wire:model="site_description" rows="3" maxlength="300"
                                      class="form-control @error('site_description') is-invalid @enderror"></textarea>
                            @error('site_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">توضیح کوتاهی که موتورهای جستجو زیر عنوان سایت نشان می‌دهند (حداکثر ۳۰۰ کاراکتر).</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div @class(['card h-100', 'border-warning' => $maintenance_mode])>
                    <div class="card-body">
                        <h6 class="card-title mb-3">حالت توسعه</h6>

                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" role="switch" id="maintenance_mode" wire:model.live="maintenance_mode">
                            <label class="form-check-label fw-bold" for="maintenance_mode">نمایش صفحه «در حال توسعه هستیم»</label>
                        </div>
                        <p class="text-muted small">
                            وقتی فعال باشد، به جای سایت صفحه «در حال توسعه» نمایش داده می‌شود و از فرم ورود فقط
                            <strong>مدیر اصلی</strong> و <strong>نویسندگان</strong> می‌توانند وارد شوند. این افراد سایت را عادی می‌بینند.
                            کاربران دیگری که وارد شده‌اند از حساب خارج می‌شوند.
                        </p>

                        <div x-show="$wire.maintenance_mode" x-cloak>
                            <label for="maintenance_message" class="form-label">متن صفحه در حال توسعه</label>
                            <textarea id="maintenance_message" wire:model="maintenance_message" rows="3" maxlength="500"
                                      class="form-control @error('maintenance_message') is-invalid @enderror"
                                      placeholder="{{ \App\Models\Setting::maintenanceMessage() }}"></textarea>
                            @error('maintenance_message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">خالی بماند، متن پیش‌فرض نمایش داده می‌شود.</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary mt-3" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">ذخیره تنظیمات</span>
            <span wire:loading wire:target="save">در حال ذخیره...</span>
        </button>
    </form>
</div>
