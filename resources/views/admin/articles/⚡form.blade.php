<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public ?Post $post = null;

    public string $title = '';
    public string $slug = '';
    public string $user_id = '';
    public string $content = '';
    public string $status = 'draft';
    public ?int $published_at = null;
    public $image = null;
    public array $categories = [];
    public array $tags = [];
    public bool $slugTouched = false;

    public function mount(Post $post): void
    {
        if (! $post->exists) {
            $this->user_id = (string) auth()->id();

            return;
        }

        abort_unless($post->isArticle(), 404);

        $this->post = $post;
        $this->title = $post->title;
        $this->slug = $post->slug;
        $this->user_id = (string) $post->user_id;
        $this->content = $post->content ?? '';
        $this->status = $post->status;
        $this->published_at = $post->published_at?->timestamp;
        $this->categories = $post->categories()->pluck('categories.id')->map(fn ($id) => (string) $id)->all();
        $this->tags = $post->tags()->pluck('tags.id')->map(fn ($id) => (string) $id)->all();
        $this->slugTouched = true;
    }

    public function imagePreview(): ?string
    {
        if ($this->image && ! $this->getErrorBag()->has('image')) {
            return 'data:'.$this->image->getMimeType().';base64,'.base64_encode($this->image->get());
        }

        return $this->post?->image_url;
    }

    private function uniqueFileName($file): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim(preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '-', $name), '-_') ?: 'file';
        $name = Str::limit($name, 100, '');
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension()));

        return $name.'_'.now()->format('YmdHis').'.'.$ext;
    }

    #[Computed]
    public function userOptions()
    {
        return User::orderBy('first_name')->get(['id', 'first_name', 'last_name']);
    }

    #[Computed]
    public function categoryOptions(): array
    {
        return Category::treeOptions();
    }

    #[Computed]
    public function allTags()
    {
        return Tag::orderBy('name')->get(['id', 'name']);
    }

    public function updatedTitle(): void
    {
        if (! $this->slugTouched) {
            $this->slug = Post::uniqueSlug($this->title, $this->post?->id);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugTouched = true;
    }

    public function generateSlug(): void
    {
        $this->slug = Post::uniqueSlug($this->title, $this->post?->id);
        $this->slugTouched = false;
        $this->resetValidation('slug');
    }

    public function updatedImage(): void
    {
        $this->validateOnly('image');
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'max:190', 'regex:/^[\p{L}\p{N}_]+$/u', Rule::unique('posts', 'slug')->ignore($this->post?->id)],
            'content' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'categories' => ['nullable', 'array'],
            'categories.*' => [Rule::exists('categories', 'id')],
            'tags' => ['nullable', 'array'],
            'tags.*' => [Rule::exists('tags', 'id')],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'published_at' => ['nullable', 'integer'],
            'user_id' => ['required', Rule::exists('users', 'id')],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'unique' => 'این :attribute قبلا ثبت شده است.',
            'exists' => ':attribute انتخاب شده معتبر نیست.',
            'in' => ':attribute انتخاب شده معتبر نیست.',
            'integer' => ':attribute معتبر نیست.',
            'slug.regex' => 'slug فقط می‌تواند شامل حروف، عدد و _ باشد.',
            'image.image' => 'فایل تصویر شاخص باید تصویر باشد.',
            'image.mimes' => 'فرمت تصویر شاخص باید jpg، png یا webp باشد.',
            'image.max' => 'حجم تصویر شاخص نباید بیشتر از ۴ مگابایت باشد.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'title' => 'عنوان',
            'slug' => 'slug',
            'content' => 'متن نوشته',
            'image' => 'تصویر شاخص',
            'status' => 'وضعیت انتشار',
            'user_id' => 'نویسنده',
            'published_at' => 'تاریخ انتشار',
            'categories' => 'دسته‌بندی‌ها',
            'tags' => 'برچسب‌ها',
        ];
    }

    public function save()
    {
        $allowed = $this->post
            ? Gate::allows('update-article', $this->post)
            : Gate::allows('create-article');

        if (! $allowed) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای این عملیات را ندارید.');

            return null;
        }

        $this->slug = Post::makeSlug($this->slug);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $publishedAt = $this->published_at ? Carbon::createFromTimestamp($this->published_at) : null;
        if ($this->status === 'published' && ! $publishedAt) {
            $publishedAt = now();
        }

        $data = [
            'type' => 'article',
            'title' => trim($this->title),
            'slug' => $this->slug,
            'content' => HtmlSanitizer::clean($this->content) ?: null,
            'status' => $this->status,
            'published_at' => $publishedAt,
            'user_id' => Gate::allows('choose-author') ? (int) $this->user_id : ($this->post?->user_id ?? auth()->id()),
        ];

        $oldImage = null;

        try {
            if ($this->image) {
                $data['image'] = $this->image->storeAs(
                    'posts',
                    $this->uniqueFileName($this->image),
                    ['disk' => 'public']
                );
                $oldImage = $this->post?->image;
            }

            if ($this->post) {
                $this->post->update($data);
                $post = $this->post;
            } else {
                $post = Post::create($data + ['main_user_id' => auth()->id()]);
            }

            $post->categories()->sync($this->categories);
            $post->tags()->sync($this->tags);

            if ($oldImage) {
                Storage::disk('public')->delete($oldImage);
            }
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره اطلاعات با خطا مواجه شد. دوباره تلاش کنید.');

            return null;
        }

        if ($this->post) {
            $this->post->refresh();
            $this->status = $this->post->status;
            $this->published_at = $this->post->published_at?->timestamp;
            $this->reset('image');
            $this->dispatch('notify', type: 'success', message: 'نوشته با موفقیت ویرایش شد.');

            return null;
        }

        session()->flash('success', 'نوشته جدید با موفقیت ثبت شد.');

        return $this->redirectRoute('articles.index');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">
            @if ($post)
                ویرایش نوشته: {{ \Illuminate\Support\Str::limit($post->title, 50) }}
            @else
                ثبت نوشته جدید
            @endif
        </h5>

        <a href="{{ route('articles.index') }}" class="btn btn-outline-secondary btn-icon-text">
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
                            <label for="title" class="form-label">عنوان <span class="text-danger">*</span></label>
                            <input type="text" id="title" wire:model.live.debounce.400ms="title"
                                   class="form-control @error('title') is-invalid @enderror"
                                   placeholder="عنوان نوشته را وارد کنید">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="slug" class="form-label">slug (آدرس اینترنتی) <span class="text-danger">*</span></label>
                            <div class="input-group has-validation">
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

                        <div>
                            <label class="form-label">متن نوشته <span class="text-danger">*</span></label>
                            <div wire:ignore class="editor-lg">
                                <div id="content-editor"></div>
                            </div>
                            @error('content') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-3">انتشار</h6>

                        @can('choose-author')
                            <div class="mb-3">
                                <label for="user_id" class="form-label">نویسنده <span class="text-danger">*</span></label>
                                <select id="user_id" wire:model="user_id"
                                        class="form-select @error('user_id') is-invalid @enderror">
                                    @foreach ($this->userOptions as $user)
                                        <option value="{{ $user->id }}">{{ $user->first_name }} {{ $user->last_name }}</option>
                                    @endforeach
                                </select>
                                @error('user_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endcan

                        <div class="mb-3">
                            <label for="status" class="form-label">وضعیت</label>
                            <select id="status" wire:model="status" class="form-select @error('status') is-invalid @enderror">
                                <option value="draft">پیش‌نویس</option>
                                <option value="published">منتشر شده</option>
                            </select>
                            @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="published_at_picker" class="form-label">تاریخ و ساعت انتشار</label>
                            <div wire:ignore>
                                <input type="text" id="published_at_picker" dir="ltr" autocomplete="off"
                                       class="form-control text-start" placeholder="خالی = زمان فعلی">
                            </div>
                            <div class="form-text">اگر تاریخ آینده انتخاب شود، نوشته زمان‌بندی می‌شود.</div>
                            @error('published_at') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>

                        <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="save">{{ $post ? 'ذخیره تغییرات' : 'ثبت نوشته' }}</span>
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
                        <p class="text-muted small mb-0">اختیاری — jpg، png، webp تا ۴ مگابایت</p>
                        @error('image') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title mb-3">دسته‌بندی و برچسب</h6>

                        <div class="mb-3">
                            <label for="categories" class="form-label">دسته‌بندی‌ها</label>
                            <div wire:ignore>
                                <select id="categories" class="form-select" multiple>
                                    @foreach ($this->categoryOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('categories') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>

                        <div>
                            <label for="tags" class="form-label">برچسب‌ها</label>
                            <div wire:ignore>
                                <select id="tags" class="form-select" multiple>
                                    @foreach ($this->allTags as $tag)
                                        <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @error('tags') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>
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

    const select2Options = (placeholder) => ({
        dir: 'rtl',
        width: '100%',
        placeholder: placeholder,
        closeOnSelect: false,
        language: {noResults: () => 'موردی یافت نشد'},
    });

    const categorySelect = $('#categories');
    categorySelect.select2(select2Options('دسته‌بندی‌ها را انتخاب کنید'));
    categorySelect.val($wire.categories).trigger('change');
    categorySelect.on('change', () => $wire.categories = categorySelect.val() ?? []);

    const tagSelect = $('#tags');
    tagSelect.select2(select2Options('برچسب‌ها را انتخاب کنید'));
    tagSelect.val($wire.tags).trigger('change');
    tagSelect.on('change', () => $wire.tags = tagSelect.val() ?? []);

    const publishInput = $('#published_at_picker');
    if (publishInput.length) {
        const publishPicker = publishInput.persianDatepicker({
            initialValue: false,
            format: 'YYYY/MM/DD  HH:mm',
            autoClose: false,
            timePicker: {
                enabled: true,
                second: {enabled: false},
                meridian: {enabled: false},
            },
            toolbox: {calendarSwitch: {enabled: false}},
            onSelect: () => setTimeout(() => {
                const unix = publishPicker.getState().selected.unixDate;
                $wire.published_at = Math.floor(unix / 60000) * 60;
            }),
        });

        if ($wire.published_at) {
            publishPicker.setDate($wire.published_at * 1000);
        }
    }
</script>
@endscript
