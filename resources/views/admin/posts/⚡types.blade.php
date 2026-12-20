<?php

use App\Models\Post;
use App\Models\PostType;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::admin'), Title('دسته‌بندی آثار')] class extends Component
{
    public array $slugs = [];

    public function mount(): void
    {
        $this->ensureDefaults();
        $this->loadSlugs();
    }

    private function ensureDefaults(): void
    {
        $defaults = [
            ['key' => 'visual', 'name' => 'نگاره‌ها', 'slug' => 'نگاره‌ها', 'sort_order' => 1],
            ['key' => 'audio', 'name' => 'نواها', 'slug' => 'نواها', 'sort_order' => 2],
            ['key' => 'video', 'name' => 'نماها', 'slug' => 'نماها', 'sort_order' => 3],
            ['key' => 'poem', 'name' => 'سروده‌ها', 'slug' => 'سروده‌ها', 'sort_order' => 4],
        ];

        foreach ($defaults as $row) {
            PostType::firstOrCreate(['key' => $row['key']], $row);
        }
    }

    private function loadSlugs(): void
    {
        $this->slugs = PostType::orderBy('sort_order')->pluck('slug', 'id')->all();
    }

    #[Computed]
    public function types()
    {
        return PostType::orderBy('sort_order')->get();
    }

    public function save(): void
    {
        if (Gate::denies('manage-content')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای تغییر نامک آثار را ندارید.');

            return;
        }

        $items = $this->types;

        foreach ($items as $item) {
            $raw = (string) ($this->slugs[$item->id] ?? '');
            $this->slugs[$item->id] = PostType::makeSlug($raw);
        }

        $rules = [];
        $messages = [];
        $attributes = [];

        foreach ($items as $item) {
            $key = 'slugs.'.$item->id;
            $rules[$key] = [
                'required',
                'max:190',
                'regex:/^[\p{L}\p{N}_]+$/u',
                Rule::unique('post_types', 'slug')->ignore($item->id),
            ];
            $attributes[$key] = 'نامک '.$item->name;
            $messages["{$key}.required"] = ':attribute را وارد کنید.';
            $messages["{$key}.regex"] = ':attribute فقط می‌تواند شامل حروف، عدد و _ باشد.';
            $messages["{$key}.unique"] = 'این :attribute قبلا استفاده شده است.';
        }

        $this->validate($rules, $messages, $attributes);

        // بررسی تکراری نبودن نامک‌ها بین خود چهار دسته
        if (count(array_unique($this->slugs)) !== count($this->slugs)) {
            $this->dispatch('notify', type: 'error', message: 'نامک هر چهار دسته باید یکتا باشد.');

            return;
        }

        foreach ($items as $item) {
            $item->update(['slug' => $this->slugs[$item->id]]);
        }

        PostType::flushCache();
        $this->dispatch('notify', type: 'success', message: 'نامک دسته‌بندی آثار با موفقیت ذخیره شد.');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-1">دسته‌بندی آثار هنری</h5>
            <p class="text-muted small mb-0">چهار قالب آثار هنری ثابت هستند؛ در این بخش می‌توانید نامک (آدرس اینترنتی) هر دسته را مدیریت کنید.</p>
        </div>
        <a href="{{ route('posts.index') }}" class="btn btn-outline-secondary btn-icon-text">
            <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
            بازگشت به آثار هنری
        </a>
    </div>

    <div class="card">
        <form wire:submit="save" novalidate>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>عنوان دسته</th>
                            <th>نامک (Slug)</th>
                            <th>پیش‌نمایش آدرس</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($this->types as $item)
                            <tr wire:key="pt-{{ $item->id }}">
                                <td class="fw-bold">
                                    {{ \App\Models\Post::TYPES[$item->key]['label'] ?? $item->name }}
                                </td>
                                <td style="max-width: 280px">
                                    <input type="text"
                                           wire:model.live.debounce.300ms="slugs.{{ $item->id }}"
                                           dir="auto"
                                           class="form-control @error('slugs.'.$item->id) is-invalid @enderror">
                                    @error('slugs.'.$item->id)
                                    <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </td>
                                <td dir="ltr" class="text-end text-muted">
                                    <code>/{{ $slugs[$item->id] ?? $item->slug }}</code>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save">ذخیره نامک‌ها</span>
                    <span wire:loading wire:target="save">در حال ذخیره...</span>
                </button>
            </div>
        </form>
    </div>
</div>
