<?php

use App\Models\Page;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public ?Page $page = null;

    public string $title = '';
    public string $slug = '';
    public string $content = '';
    public string $meta_description = '';
    public bool $is_active = true;
    public $image = null;
    public bool $removeImage = false;
    public bool $slugTouched = false;

    public function mount(Page $page): void
    {
        if (! $page->exists) {
            return;
        }

        $this->page = $page;
        $this->title = $page->title;
        $this->slug = $page->slug;
        $this->content = $page->content ?? '';
        $this->meta_description = $page->meta_description ?? '';
        $this->is_active = $page->is_active;
        $this->slugTouched = true;
    }

    public function imagePreview(): ?string
    {
        if ($this->image && ! $this->getErrorBag()->has('image')) {
            return 'data:'.$this->image->getMimeType().';base64,'.base64_encode($this->image->get());
        }

        return $this->removeImage ? null : $this->page?->image_url;
    }

    public function clearImage(): void
    {
        $this->image = null;
        $this->removeImage = true;
    }

    public function updatedTitle(): void
    {
        if (! $this->slugTouched) {
            $this->slug = Page::uniqueSlug($this->title, $this->page?->id);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugTouched = true;
    }

    public function generateSlug(): void
    {
        $this->slug = Page::uniqueSlug($this->title, $this->page?->id);
        $this->slugTouched = false;
        $this->resetValidation('slug');
    }

    public function updatedImage(): void
    {
        $this->removeImage = false;
        $this->validateOnly('image');
    }

    private function uniqueFileName($file): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim(preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '-', $name), '-_') ?: 'page';
        $name = Str::limit($name, 100, '');
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension()));

        return $name.'_'.now()->format('YmdHis').'.'.$ext;
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'max:190', 'regex:/^[\p{L}\p{N}_]+$/u', Rule::unique('pages', 'slug')->ignore($this->page?->id)],
            'content' => ['required', 'string'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'unique' => 'این :attribute قبلا ثبت شده است.',
            'slug.regex' => 'slug فقط می‌تواند شامل حروف، عدد و _ باشد.',
            'image.image' => 'فایل تصویر باید تصویر باشد.',
            'image.mimes' => 'فرمت تصویر باید jpg، png یا webp باشد.',
            'image.max' => 'حجم تصویر نباید بیشتر از ۴ مگابایت باشد.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'title' => 'عنوان برگه',
            'slug' => 'slug',
            'content' => 'محتوای برگه',
            'meta_description' => 'توضیحات سئو',
            'image' => 'تصویر شاخص',
        ];
    }

    public function save()
    {
        if (Gate::denies('manage-pages')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای این عملیات را ندارید.');

            return null;
        }

        $this->slug = Page::makeSlug($this->slug);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $data = [
            'title' => trim($this->title),
            'slug' => $this->slug,
            'content' => HtmlSanitizer::clean($this->content) ?: null,
            'meta_description' => trim($this->meta_description) ?: null,
            'is_active' => $this->is_active,
        ];

        $oldImage = null;

        try {
            if ($this->image) {
                $data['image'] = $this->image->storeAs(
                    'pages',
                    $this->uniqueFileName($this->image),
                    ['disk' => 'public']
                );
                $oldImage = $this->page?->image;
            } elseif ($this->removeImage && $this->page?->image) {
                $data['image'] = null;
                $oldImage = $this->page->image;
            }

            if ($this->page) {
                $this->page->update($data);
            } else {
                Page::create($data + ['user_id' => auth()->id()]);
            }

            if ($oldImage) {
                Storage::disk('public')->delete($oldImage);
            }
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره اطلاعات با خطا مواجه شد. دوباره تلاش کنید.');

            return null;
        }

        if ($this->page) {
            $this->page->refresh();
            $this->reset('image', 'removeImage');
            $this->dispatch('notify', type: 'success', message: 'برگه با موفقیت ویرایش شد.');

            return null;
        }

        session()->flash('success', 'برگه جدید با موفقیت ثبت شد.');

        return $this->redirectRoute('pages.index');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">
            @if ($page)
                ویرایش برگه: {{ \Illuminate\Support\Str::limit($page->title, 50) }}
            @else
                ثبت برگه جدید
            @endif
        </h5>

        <a href="{{ route('pages.index') }}" class="btn btn-outline-secondary btn-icon-text">
            <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
            بازگشت به لیست
        </a>
    </div>

    <form wire:submit="save" novalidate>
        <div class="row">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="title" class="form-label">عنوان برگه <span class="text-danger">*</span></label>
                            <input type="text" id="title" wire:model.live.debounce.400ms="title"
                                   class="form-control @error('title') is-invalid @enderror"
                                   placeholder="مثلا: درباره ما یا تماس با ما">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="slug" class="form-label">slug (آدرس اینترنتی) <span class="text-danger">*</span></label>
                            <div class="input-group has-validation">
                                <span class="input-group-text" dir="ltr">/</span>
                                <input type="text" id="slug" wire:model.blur="slug" dir="auto"
                                       class="form-control @error('slug') is-invalid @enderror"
                                       placeholder="از روی عنوان ساخته می‌شود">
                                <button type="button" wire:click="generateSlug" class="btn btn-outline-secondary"
                                        title="ساخت دوباره از روی عنوان">
                                    <span wire:ignore><i data-feather="refresh-cw" style="width:15px;height:15px"></i></span>
                                </button>
                                @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">محتوای برگه <span class="text-danger">*</span></label>
                            <div wire:ignore class="editor-lg">
                                <div id="content-editor"></div>
                            </div>
                            @error('content') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>

                        <div>
                            <label for="meta_description" class="form-label">توضیحات کوتاه (سئو)</label>
                            <textarea id="meta_description" wire:model="meta_description" rows="2"
                                      class="form-control @error('meta_description') is-invalid @enderror"
                                      placeholder="اختیاری — توضیح کوتاه برگه برای موتورهای جستجو"></textarea>
                            @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-3">انتشار</h6>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" wire:model="is_active">
                            <label class="form-check-label" for="is_active">فعال (قابل مشاهده در سایت)</label>
                        </div>

                        @if ($page && $page->is_active)
                            <div class="mb-3">
                                <a href="{{ $page->url }}" target="_blank" rel="noopener" class="small">
                                    مشاهده برگه در سایت
                                </a>
                            </div>
                        @endif

                        <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="save">{{ $page ? 'ذخیره تغییرات' : 'ثبت برگه' }}</span>
                            <span wire:loading wire:target="save">در حال ذخیره...</span>
                        </button>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-3">تصویر شاخص</h6>
                        <div class="text-center mb-2">
                            <label for="image" class="poster-box">
                                @if ($preview = $this->imagePreview())
                                    <img src="{{ $preview }}" alt="تصویر شاخص">
                                @else
                                    <span class="text-muted text-center">
                                        <span wire:ignore><i data-feather="image" class="mb-2"></i></span><br>
                                        برای انتخاب تصویر کلیک کنید
                                    </span>
                                @endif
                            </label>
                            <input type="file" id="image" wire:model="image" accept="image/png,image/jpeg,image/webp" class="d-none">
                            <div wire:loading wire:target="image" class="small text-primary mt-1">در حال بارگذاری...</div>
                        </div>
                        @if ($this->imagePreview())
                            <button type="button" wire:click="clearImage" class="btn btn-sm btn-link text-danger p-0 mb-1">حذف تصویر</button>
                        @endif
                        <p class="text-muted small mb-0">اختیاری — jpg، png، webp تا ۴ مگابایت</p>
                        @error('image') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@assets
<script src="{{ asset('assets/admin/vendors/ckeditor5/ckeditor5.umd.js') }}"></script>
<script src="{{ asset('assets/admin/vendors/ckeditor5/translations/fa.umd.js') }}"></script>
@endassets

@script
<script>
    createEditor(document.querySelector('#content-editor'), $wire, 'content');
</script>
@endscript
