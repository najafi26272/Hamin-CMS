<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public string $copyright_text = '';

    public $logo = null;
    public $footer_logo = null;
    public $sidebar_logo = null;
    public $favicon = null;

    public bool $removeLogo = false;
    public bool $removeFooterLogo = false;
    public bool $removeSidebarLogo = false;
    public bool $removeFavicon = false;

    public function mount(): void
    {
        $this->copyright_text = Setting::copyrightText();
    }

    protected function rules(): array
    {
        return [
            'copyright_text' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'footer_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'sidebar_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'favicon' => ['nullable', 'file', 'extensions:png,ico', 'mimes:png,ico', 'max:256'],
        ];
    }

    protected function messages(): array
    {
        return [
            'copyright_text.max' => 'متن کپی‌رایت نباید بیشتر از ۵۰۰ کاراکتر باشد.',
            'logo.image' => 'لوگوی اصلی باید تصویر باشد.',
            'logo.mimes' => 'فرمت لوگوی اصلی باید png، jpg یا webp باشد.',
            'logo.max' => 'حجم لوگوی اصلی نباید بیشتر از ۱ مگابایت باشد.',
            'footer_logo.image' => 'لوگوی فوتر باید تصویر باشد.',
            'footer_logo.mimes' => 'فرمت لوگوی فوتر باید png، jpg یا webp باشد.',
            'footer_logo.max' => 'حجم لوگوی فوتر نباید بیشتر از ۱ مگابایت باشد.',
            'sidebar_logo.image' => 'لوگوی سایدبار پنل مدیریت باید تصویر باشد.',
            'sidebar_logo.mimes' => 'فرمت لوگوی سایدبار پنل مدیریت باید png، jpg یا webp باشد.',
            'sidebar_logo.max' => 'حجم لوگوی سایدبار پنل مدیریت نباید بیشتر از ۱ مگابایت باشد.',
            'favicon.extensions' => 'فرمت فاوآیکن باید png یا ico باشد.',
            'favicon.mimes' => 'فرمت فاوآیکن باید png یا ico باشد.',
            'favicon.max' => 'حجم فاوآیکن نباید بیشتر از ۲۵۶ کیلوبایت باشد.',
        ];
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo');
        $this->removeLogo = false;
    }

    public function updatedFooterLogo(): void
    {
        $this->validateOnly('footer_logo');
        $this->removeFooterLogo = false;
    }

    public function updatedSidebarLogo(): void
    {
        $this->validateOnly('sidebar_logo');
        $this->removeSidebarLogo = false;
    }

    public function updatedFavicon(): void
    {
        $this->validateOnly('favicon');
        $this->removeFavicon = false;
    }

    public function clearImage(string $field): void
    {
        $map = [
            'logo' => 'removeLogo',
            'footer_logo' => 'removeFooterLogo',
            'sidebar_logo' => 'removeSidebarLogo',
            'favicon' => 'removeFavicon',
        ];

        if (! isset($map[$field])) {
            return;
        }

        $this->{$field} = null;
        $this->{$map[$field]} = true;
    }

    public function save(): void
    {
        if (Gate::denies('manage-settings')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای این عملیات را ندارید.');

            return;
        }

        $this->copyright_text = trim($this->copyright_text);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $disk = Storage::disk('public');
        $values = [
            'copyright_text' => $this->copyright_text,
        ];

        $stored = [];
        $obsolete = [];

        $imageFields = [
            'logo' => $this->removeLogo,
            'footer_logo' => $this->removeFooterLogo,
            'sidebar_logo' => $this->removeSidebarLogo,
            'favicon' => $this->removeFavicon,
        ];

        foreach ($imageFields as $field => $remove) {
            $old = Setting::get($field);

            if ($this->{$field}) {
                $values[$field] = $stored[] = $this->{$field}->store('settings', 'public');
            } elseif ($remove) {
                $values[$field] = null;
            } else {
                continue;
            }

            if ($old) {
                $obsolete[] = $old;
            }
        }

        try {
            Setting::set($values);
        } catch (\Throwable $e) {
            report($e);
            $disk->delete($stored);
            $this->dispatch('notify', type: 'error', message: 'ذخیره با خطا مواجه شد. دوباره تلاش کنید.');

            return;
        }

        $disk->delete($obsolete);

        $this->reset('logo', 'footer_logo', 'sidebar_logo', 'favicon', 'removeLogo', 'removeFooterLogo', 'removeSidebarLogo', 'removeFavicon');
        $this->copyright_text = Setting::copyrightText();
        $this->dispatch('notify', type: 'success', message: 'تنظیمات پوسته ذخیره شد.');
    }
};
?>

@php
    $logoUrl = \App\Models\Setting::logoUrl();
    $footerLogoUrl = \App\Models\Setting::footerLogoUrl();
    $sidebarLogoUrl = \App\Models\Setting::sidebarLogoUrl();
    $faviconUrl = \App\Models\Setting::faviconUrl();

    $imageCards = [
        'logo' => [
            'title' => 'لوگوی اصلی سایت (هدر)',
            'url' => $logoUrl,
            'default_url' => asset('assets/front/images/logo.png'),
            'custom' => (bool) \App\Models\Setting::get('logo'),
            'remove' => $removeLogo,
            'accept' => 'image/png,image/jpeg,image/webp',
            'hint' => 'در هدر سایت و هدر موبایل پنل نمایش داده می‌شود. فرمت png، jpg یا webp تا ۱ مگابایت.',
            'dark_preview' => false,
            'square' => false,
        ],
        'footer_logo' => [
            'title' => 'لوگوی فوتر سایت',
            'url' => $footerLogoUrl,
            'default_url' => $logoUrl,
            'custom' => (bool) \App\Models\Setting::get('footer_logo'),
            'remove' => $removeFooterLogo,
            'accept' => 'image/png,image/jpeg,image/webp',
            'hint' => 'در پایین صفحه‌های سایت نمایش داده می‌شود. اگر خالی باشد، همان لوگوی اصلی استفاده می‌شود.',
            'dark_preview' => false,
            'square' => false,
        ],
        'sidebar_logo' => [
            'title' => 'لوگوی سایدبار پنل مدیریت',
            'url' => $sidebarLogoUrl,
            'default_url' => asset('assets/front/images/logo2.png'),
            'custom' => (bool) \App\Models\Setting::get('sidebar_logo'),
            'remove' => $removeSidebarLogo,
            'accept' => 'image/png,image/jpeg,image/webp',
            'hint' => 'در بالای سایدبار پنل مدیریت نمایش داده می‌شود. پیشنهاد: لوگوی روشن با زمینه شفاف (png).',
            'dark_preview' => true,
            'square' => false,
        ],
        'favicon' => [
            'title' => 'فاوآیکن (آیکن تب مرورگر)',
            'url' => $faviconUrl,
            'default_url' => asset('assets/front/images/icon.png'),
            'custom' => (bool) \App\Models\Setting::get('favicon'),
            'remove' => $removeFavicon,
            'accept' => '.png,.ico,image/png,image/x-icon',
            'hint' => 'آیکن تب مرورگر در سایت و پنل. فرمت png یا ico مربعی تا ۲۵۶ کیلوبایت (پیشنهاد ۱۹۲×۱۹۲ پیکسل).',
            'dark_preview' => false,
            'square' => true,
        ],
    ];
@endphp

<div>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h5 class="mb-1">تنظیمات پوسته</h5>
            <p class="text-muted small mb-0">مدیریت لوگوهای سایت و پنل مدیریت، فاوآیکن و متن کپی‌رایت</p>
        </div>
        <a href="{{ route('site.home') }}" target="_blank" class="btn btn-outline-secondary btn-sm">
            <i data-feather="external-link" class="icon-sm me-1"></i> مشاهده سایت
        </a>
    </div>

    <form wire:submit="save" novalidate>
        <div class="row g-3">
            @foreach ($imageCards as $field => $cfg)
                @php
                    $upload = $this->{$field};
                    $preview = $cfg['url'];
                    if ($upload && ! $errors->has($field)) {
                        $preview = $upload->isPreviewable() ? $upload->temporaryUrl() : null;
                    } elseif ($cfg['remove']) {
                        $preview = $cfg['default_url'];
                    }
                @endphp
                <div class="col-md-6" wire:key="theme-image-{{ $field }}">
                    <div class="card h-100">
                        <div class="card-body">
                            <h6 class="card-title mb-3">{{ $cfg['title'] }}</h6>

                            <div @class([
                                'settings-preview',
                                'settings-preview-square' => $cfg['square'],
                                'settings-preview-sidebar' => $cfg['dark_preview'],
                            ])>
                                @if ($preview)
                                    <img src="{{ $preview }}" alt="{{ $cfg['title'] }}">
                                @else
                                    <span class="text-muted small">{{ $upload?->getClientOriginalName() }}</span>
                                @endif
                                <span class="settings-preview-loading" wire:loading.flex wire:target="{{ $field }}">
                                    <span class="spinner-border spinner-border-sm text-light"></span>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                                <label for="theme-{{ $field }}" class="btn btn-sm btn-outline-primary mb-0">انتخاب تصویر</label>
                                <input type="file" id="theme-{{ $field }}" wire:model="{{ $field }}" accept="{{ $cfg['accept'] }}" class="d-none">

                                @if ($upload || ($cfg['custom'] && ! $cfg['remove']))
                                    <button type="button" class="btn btn-sm btn-outline-danger" wire:click="clearImage('{{ $field }}')">برگشت به پیش‌فرض</button>
                                @endif

                                @if ($upload)
                                    <span class="badge bg-info">پس از ذخیره اعمال می‌شود</span>
                                @elseif ($cfg['remove'])
                                    <span class="badge bg-warning text-dark">پس از ذخیره، تصویر پیش‌فرض نمایش داده می‌شود</span>
                                @endif
                            </div>
                            @error($field) <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                            <small class="text-muted d-block mt-2">{{ $cfg['hint'] }}</small>
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h6 class="card-title mb-3">متن کپی‌رایت</h6>

                        <div class="mb-0">
                            <label for="copyright_text" class="form-label">متن پایین صفحه (فوتر سایت و پنل مدیریت)</label>
                            <textarea id="copyright_text" wire:model="copyright_text" rows="3" maxlength="500"
                                      class="form-control @error('copyright_text') is-invalid @enderror"
                                      placeholder="متن کپی‌رایت سایت و پنل مدیریت..."></textarea>
                            @error('copyright_text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted d-block mt-1">
                                این متن هم در فوتر سایت و هم در پایین پنل مدیریت نمایش داده می‌شود. می‌توانید آن را در دو خط بنویسید.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary mt-3" wire:loading.attr="disabled" wire:target="save,logo,footer_logo,sidebar_logo,favicon">
            <span wire:loading.remove wire:target="save">ذخیره تنظیمات پوسته</span>
            <span wire:loading wire:target="save">در حال ذخیره...</span>
        </button>
    </form>
</div>
