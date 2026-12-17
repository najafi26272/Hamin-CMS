<?php

use App\Models\SiteFont;
use App\Models\SiteFontSetting;
use App\Services\SiteFontService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component {
    use WithFileUploads;

    private const ALLOWED_EXTENSIONS = ['woff2', 'woff', 'ttf', 'otf'];
    private const UPLOAD_DIR = 'uploads/fonts';

    public string $name = '';
    public string $weightMode = 'variable';
    public string $singleWeight = '400';
    public $file = null;
    public int $uploadKey = 0;

    public array $assign = [];
    public array $assignWeight = [];

    public function mount(): void
    {
        $saved = SiteFontSetting::all()->keyBy('slot');
        $repByFontId = $this->representativeIdMap();

        foreach (array_keys(SiteFontService::SLOTS) as $slot) {
            $row = $saved->get($slot);
            $fontId = $row?->site_font_id;
            $this->assign[$slot] = $fontId && isset($repByFontId[$fontId])
                ? (string) $repByFontId[$fontId]
                : '';
            $this->assignWeight[$slot] = (string) ($row?->font_weight ?? '');
        }
    }

    private function representativeIdMap(): array
    {
        $map = [];
        $grouped = SiteFont::orderBy('id')->get()->groupBy(fn (SiteFont $f) => SiteFont::familyKey($f->name));

        foreach ($grouped as $items) {
            $repId = $items->first()->id;
            foreach ($items as $item) {
                $map[$item->id] = $repId;
            }
        }

        return $map;
    }

    #[Computed]
    public function fonts(): Collection
    {
        return SiteFont::orderBy('id')->get();
    }

    #[Computed]
    public function fontFamilies(): array
    {
        $groups = [];

        foreach ($this->fonts->groupBy(fn (SiteFont $f) => SiteFont::familyKey($f->name)) as $key => $items) {
            $sorted = $items->sortBy(fn (SiteFont $f) => $f->weight === '100 900' ? 0 : (int) $f->weight)->values();
            $first = $sorted->first();
            $previewWeight = $first->weight === '100 900' ? '400' : $first->weight;
            $hasVariable = $sorted->contains(fn (SiteFont $f) => $f->weight === '100 900');

            $weightSummary = $hasVariable
                ? 'متغیر ۱۰۰ تا ۹۰۰'
                : 'وزن‌ها: ' . $sorted->pluck('weight')->implode('، ');

            $groups[] = [
                'key' => $key,
                'name' => $first->name,
                'rep_id' => $first->id,
                'css_family' => $first->cssFamily(),
                'preview_weight' => $previewWeight,
                'weight_summary' => $weightSummary,
                'items' => $sorted,
            ];
        }

        return array_reverse($groups);
    }

    #[Computed]
    public function headingSections(): array
    {
        return SiteFontService::slotsByGroup('headings');
    }

    #[Computed]
    public function generalSections(): array
    {
        return SiteFontService::slotsByGroup('general');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'weightMode' => ['required', 'in:variable,single'],
            'singleWeight' => ['required_if:weightMode,single', 'in:' . implode(',', array_keys(SiteFont::ASSIGNABLE_WEIGHTS))],
            'file' => [
                'required',
                'file',
                'max:5120',
                function (string $attribute, $value, $fail) {
                    $ext = strtolower($value?->getClientOriginalExtension() ?? '');
                    if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                        $fail('فرمت فایل باید woff2، woff، ttf یا otf باشد.');
                    }
                },
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'file.max' => 'حجم فایل فونت نباید بیشتر از ۵ مگابایت باشد.',
            'file.required' => 'فایل فونت را انتخاب کنید.',
            'file.file' => 'فایل انتخاب‌شده معتبر نیست.',
            'in' => ':attribute انتخاب‌شده معتبر نیست.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'نام خانواده فونت',
            'weightMode' => 'نوع فایل فونت',
            'singleWeight' => 'وزن فونت',
            'file' => 'فایل فونت',
        ];
    }

    public function updatedFile(): void
    {
        $this->validateOnly('file');

        if (!$this->file) {
            return;
        }

        $rawName = pathinfo($this->file->getClientOriginalName(), PATHINFO_FILENAME);
        $detected = $this->detectFromFilename($rawName);

        if ($this->name === '' && $detected['family'] !== '') {
            $this->name = Str::limit($detected['family'], 80, '');
        }

        if ($detected['weight'] === '100 900') {
            $this->weightMode = 'variable';
        } elseif ($detected['weight'] !== null) {
            $this->weightMode = 'single';
            $this->singleWeight = $detected['weight'];
        }
    }

    private function detectFromFilename(string $filename): array
    {
        $lower = strtolower($filename);
        $weight = null;

        if (preg_match('/(^|[-_\s])(vf|var|variable)($|[-_\s])/i', $lower)) {
            $weight = '100 900';
        } elseif (preg_match('/extra[\s_-]?light|ultra[\s_-]?light|\b200\b/i', $lower)) {
            $weight = '200';
        } elseif (preg_match('/semi[\s_-]?bold|demi[\s_-]?bold|\b600\b/i', $lower)) {
            $weight = '600';
        } elseif (preg_match('/extra[\s_-]?bold|ultra[\s_-]?bold|\b800\b/i', $lower)) {
            $weight = '800';
        } elseif (preg_match('/\bthin\b|hairline|\b100\b/i', $lower)) {
            $weight = '100';
        } elseif (preg_match('/\blight\b|\b300\b/i', $lower)) {
            $weight = '300';
        } elseif (preg_match('/\bregular\b|\bnormal\b|\bbook\b|\b400\b/i', $lower)) {
            $weight = '400';
        } elseif (preg_match('/\bmedium\b|\b500\b/i', $lower)) {
            $weight = '500';
        } elseif (preg_match('/\bblack\b|\bheavy\b|\bfat\b|\b900\b/i', $lower)) {
            $weight = '900';
        } elseif (preg_match('/\bbold\b|\b700\b/i', $lower)) {
            $weight = '700';
        }

        $clean = preg_replace('/[-_\s]*(extra[\s_-]?light|ultra[\s_-]?light|semi[\s_-]?bold|demi[\s_-]?bold|extra[\s_-]?bold|ultra[\s_-]?bold|variable|regular|normal|medium|light|heavy|black|bold|thin|book|vf|web|woff2?|[1-9]00)\b/i', '', $filename);
        $clean = trim((string) preg_replace('/[-_]+/', ' ', (string) $clean));

        return [
            'family' => $clean !== '' ? $clean : trim($filename),
            'weight' => $weight,
        ];
    }

    public function selectFamilyForUpload(string $familyName): void
    {
        $this->name = $familyName;
        $this->weightMode = 'single';
        $this->resetValidation();
    }

    public function uploadFont(): void
    {
        $this->validate();

        $familyName = trim($this->name);
        $resolvedWeight = $this->weightMode === 'variable' ? '100 900' : $this->singleWeight;
        $familyKey = SiteFont::familyKey($familyName);

        $duplicate = SiteFont::all()->first(
            fn (SiteFont $f) => SiteFont::familyKey($f->name) === $familyKey && $f->weight === $resolvedWeight
        );

        if ($duplicate) {
            $this->addError('singleWeight', 'این وزن قبلاً برای خانواده «' . $familyName . '» بارگذاری شده است.');

            return;
        }

        $existingFamily = SiteFont::all()->first(
            fn (SiteFont $f) => SiteFont::familyKey($f->name) === $familyKey
        );
        if ($existingFamily) {
            $familyName = $existingFamily->name;
        }

        $ext = strtolower($this->file->getClientOriginalExtension());
        $fileName = Str::random(24) . '.' . $ext;
        $dir = public_path(self::UPLOAD_DIR);

        try {
            File::ensureDirectoryExists($dir);
            File::copy($this->file->getRealPath(), $dir . DIRECTORY_SEPARATOR . $fileName);

            SiteFont::create([
                'name' => $familyName,
                'file_path' => self::UPLOAD_DIR . '/' . $fileName,
                'weight' => $resolvedWeight,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'بارگذاری فونت با خطا مواجه شد. دوباره تلاش کنید.');

            return;
        }

        app(SiteFontService::class)->flush();

        $this->reset('file');
        if ($this->weightMode === 'variable') {
            $this->reset('name');
        }
        $this->uploadKey++;
        $this->resetValidation();
        unset($this->fonts, $this->fontFamilies);

        $this->dispatch('notify', type: 'success', message: 'فایل فونت با موفقیت اضافه شد.');
    }

    public function deleteFont(int $id): void
    {
        $font = SiteFont::find($id);

        if (!$font) {
            return;
        }

        $familyKey = SiteFont::familyKey($font->name);
        $sibling = SiteFont::where('id', '!=', $font->id)
            ->orderBy('id')
            ->get()
            ->first(fn (SiteFont $f) => SiteFont::familyKey($f->name) === $familyKey);

        try {
            DB::transaction(function () use ($font, $sibling) {
                if ($sibling) {
                    SiteFontSetting::where('site_font_id', $font->id)
                        ->update(['site_font_id' => $sibling->id]);
                }
                $font->delete();
            });
            $font->deleteFile();
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'حذف فایل فونت با خطا مواجه شد.');

            return;
        }

        foreach ($this->assign as $slot => $value) {
            if ((int) $value === $id) {
                $this->assign[$slot] = $sibling ? (string) $sibling->id : '';
            }
        }

        app(SiteFontService::class)->flush();
        unset($this->fonts, $this->fontFamilies);

        $this->dispatch('notify', type: 'success', message: 'فایل فونت حذف شد.');
    }

    public function deleteFamily(string $familyKey): void
    {
        $items = SiteFont::all()->filter(fn (SiteFont $f) => SiteFont::familyKey($f->name) === $familyKey);

        if ($items->isEmpty()) {
            return;
        }

        $ids = $items->pluck('id')->all();

        try {
            DB::transaction(function () use ($ids) {
                SiteFont::whereIn('id', $ids)->delete();
            });
            foreach ($items as $font) {
                $font->deleteFile();
            }
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'حذف خانواده فونت با خطا مواجه شد.');

            return;
        }

        foreach ($this->assign as $slot => $value) {
            if (in_array((int) $value, $ids, true)) {
                $this->assign[$slot] = '';
            }
        }

        app(SiteFontService::class)->flush();
        unset($this->fonts, $this->fontFamilies);

        $this->dispatch('notify', type: 'success', message: 'خانواده فونت حذف شد و بخش‌های مرتبط به فونت پیش‌فرض برگشتند.');
    }

    public function saveAssignments(): void
    {
        $validIds = SiteFont::pluck('id')->map(fn ($v) => (string) $v)->all();
        $validWeights = array_keys(SiteFont::ASSIGNABLE_WEIGHTS);

        try {
            DB::transaction(function () use ($validIds, $validWeights) {
                foreach (array_keys(SiteFontService::SLOTS) as $slot) {
                    $value = (string) ($this->assign[$slot] ?? '');
                    $fontId = in_array($value, $validIds, true) ? (int) $value : null;

                    $weightVal = (string) ($this->assignWeight[$slot] ?? '');
                    $fontWeight = in_array($weightVal, $validWeights, true) ? $weightVal : null;

                    SiteFontSetting::updateOrCreate(
                        ['slot' => $slot],
                        ['site_font_id' => $fontId, 'font_weight' => $fontWeight]
                    );

                    $this->assign[$slot] = $fontId ? (string) $fontId : '';
                    $this->assignWeight[$slot] = $fontWeight ?? '';
                }
            });
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره تنظیمات فونت با خطا مواجه شد.');

            return;
        }

        app(SiteFontService::class)->flush();

        $this->dispatch('notify', type: 'success', message: 'تنظیمات فونت و وزن بخش‌ها ذخیره شد.');
    }

    public function resetAssignments(): void
    {
        foreach (array_keys(SiteFontService::SLOTS) as $slot) {
            $this->assign[$slot] = '';
            $this->assignWeight[$slot] = '';
        }

        $this->saveAssignments();
    }
};
?>

<div>
    <style>
        @foreach ($this->fonts as $f)
            @font-face {
                font-family: "adm-{{ $f->cssFamily() }}";
                src: url("{{ $f->url() }}") format("{{ $f->cssFormat() }}");
                font-weight: {{ $f->weight }};
                font-display: swap;
            }
        @endforeach

        .font-step-badge {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: var(--bs-primary-bg-subtle);
            color: var(--bs-primary);
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .font-drop-box {
            border: 1.5px dashed var(--bs-border-color);
            border-radius: 10px;
            padding: 14px;
            background: var(--bs-tertiary-bg);
            transition: border-color .15s ease;
        }

        .font-drop-box:hover {
            border-color: var(--bs-primary);
        }

        .font-mode-card {
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 10px 12px;
            cursor: pointer;
            transition: all .15s ease;
            display: block;
        }

        .font-mode-card.active {
            border-color: var(--bs-primary);
            background: var(--bs-primary-bg-subtle);
        }

        .font-weight-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--bs-tertiary-bg);
            border: 1px solid var(--bs-border-color);
            font-size: 12px;
        }

        .font-weight-chip button {
            border: 0;
            background: none;
            color: var(--bs-danger);
            padding: 0 2px;
            line-height: 1;
            font-size: 14px;
            cursor: pointer;
        }

        .font-slot-row {
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 12px 14px;
            background: var(--bs-body-bg);
        }
    </style>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">مدیریت فونت‌ها و تایپوگرافی سایت</h5>
    </div>

    <div class="row">
        <div class="col-lg-5 mb-3">
            <div class="card h-100" id="font-upload-card">
                <div class="card-body">
                    <h6 class="card-title mb-3">افزودن فایل فونت</h6>

                    <form wire:submit="uploadFont" novalidate>
                        <div class="mb-3" wire:key="font-upload-{{ $uploadKey }}">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="font-step-badge">۱</span>
                                <label for="font_file" class="form-label mb-0 fw-semibold">انتخاب فایل فونت <span class="text-danger">*</span></label>
                            </div>
                            <div class="font-drop-box">
                                <input type="file" id="font_file" wire:model="file"
                                       accept=".woff2,.woff,.ttf,.otf"
                                       class="form-control @error('file') is-invalid @enderror">
                                <div class="text-muted small mt-2">
                                    فرمت‌های مجاز: <code>woff2</code> (بهترین)، <code>woff</code>، <code>ttf</code>، <code>otf</code> — حداکثر ۵ مگابایت
                                </div>
                                <div wire:loading wire:target="file" class="small text-primary mt-1">
                                    در حال دریافت و تشخیص خودکار نام و وزن فایل...
                                </div>
                            </div>
                            @error('file')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="font-step-badge">۲</span>
                                <label for="font_name" class="form-label mb-0 fw-semibold">نام خانواده فونت <span class="text-danger">*</span></label>
                            </div>
                            <input type="text" id="font_name" wire:model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   placeholder="مثلاً: ایران‌یکان، دانا، پیدا">
                            @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror

                            @if (count($this->fontFamilies) > 0)
                                <div class="mt-2">
                                    <span class="text-muted small d-block mb-1">یا افزودن وزن جدید به فونت‌های موجود:</span>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($this->fontFamilies as $fam)
                                            <button type="button"
                                                    wire:click="selectFamilyForUpload('{{ addslashes($fam['name']) }}')"
                                                    class="btn btn-xs {{ mb_strtolower(trim($name)) === $fam['key'] ? 'btn-primary' : 'btn-outline-secondary' }}">
                                                {{ $fam['name'] }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="font-step-badge">۳</span>
                                <span class="form-label mb-0 fw-semibold">نوع و وزن این فایل <span class="text-danger">*</span></span>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="font-mode-card {{ $weightMode === 'variable' ? 'active' : '' }}">
                                        <input type="radio" wire:model.live="weightMode" value="variable" class="form-check-input me-1">
                                        <span class="fw-semibold small">فونت متغیر (VF)</span>
                                        <span class="d-block text-muted" style="font-size: 11px;">یک فایل برای تمام وزن‌های ۱۰۰ تا ۹۰۰</span>
                                    </label>
                                </div>
                                <div class="col-6">
                                    <label class="font-mode-card {{ $weightMode === 'single' ? 'active' : '' }}">
                                        <input type="radio" wire:model.live="weightMode" value="single" class="form-check-input me-1">
                                        <span class="fw-semibold small">فایل تک‌وزنه</span>
                                        <span class="d-block text-muted" style="font-size: 11px;">انتخاب وزن دقیق از ۱۰۰ تا ۹۰۰</span>
                                    </label>
                                </div>
                            </div>

                            @if ($weightMode === 'single')
                                <select id="single_weight" wire:model="singleWeight"
                                        class="form-select @error('singleWeight') is-invalid @enderror">
                                    @foreach (\App\Models\SiteFont::ASSIGNABLE_WEIGHTS as $val => $label)
                                        <option value="{{ $val }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('singleWeight')
                                <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted d-block mt-1">
                                    برای فونت‌های چندفایله، هر وزن را با همین نام خانواده آپلود کنید تا همه به‌صورت یک فونت یکپارچه شناخته شوند.
                                </small>
                            @else
                                @error('singleWeight')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            @endif
                        </div>

                        <button type="submit" class="btn btn-primary btn-icon-text w-100 justify-content-center"
                                wire:loading.attr="disabled" wire:target="uploadFont, file">
                            <span wire:ignore><i class="btn-icon-prepend" data-feather="upload"></i></span>
                            <span wire:loading.remove wire:target="uploadFont">ثبت و بارگذاری فونت</span>
                            <span wire:loading wire:target="uploadFont">در حال بارگذاری...</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7 mb-3">
            <div class="card h-100">
                <div class="card-body">
                    <h6 class="card-title mb-3">فونت‌های نصب‌شده</h6>

                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <div class="fw-bold">وزیرمتن <span class="badge bg-light text-muted fw-normal">پیش‌فرض سایت</span></div>
                            <span class="badge bg-primary-subtle text-primary">متغیر ۱۰۰ تا ۹۰۰</span>
                        </div>
                        <div class="text-muted small">
                            فونت پایه سایت؛ اگر برای بخشی فونتی انتخاب نشود از همین فونت استفاده می‌شود.
                        </div>
                    </div>

                    @forelse ($this->fontFamilies as $family)
                        <div class="border rounded p-3 mb-3" wire:key="family-{{ $family['key'] }}">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div>
                                    <div class="fw-bold fs-6">{{ $family['name'] }}</div>
                                    <div class="text-muted small">{{ $family['weight_summary'] }}</div>
                                </div>
                                <div class="d-flex gap-1 flex-shrink-0">
                                    <button type="button" class="btn btn-outline-primary btn-xs"
                                            wire:click="selectFamilyForUpload('{{ addslashes($family['name']) }}')"
                                            onclick="document.getElementById('font-upload-card')?.scrollIntoView({behavior:'smooth'})">
                                        + افزودن وزن
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-xs"
                                            wire:click="deleteFamily('{{ $family['key'] }}')"
                                            wire:confirm="کل خانواده فونت «{{ $family['name'] }}» و همه‌ی وزن‌های آن حذف شود؟">
                                        حذف
                                    </button>
                                </div>
                            </div>

                            <div class="py-2 px-3 rounded bg-body-tertiary mb-2"
                                 style="font-family: 'adm-{{ $family['css_family'] }}', 'iransans', sans-serif; font-weight: {{ $family['preview_weight'] }}; font-size: 17px;">
                                مجمع هنری هامین — نمونه متن فارسی ۰۱۲۳۴۵۶۷۸۹
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($family['items'] as $fontItem)
                                    <span class="font-weight-chip" wire:key="font-item-{{ $fontItem->id }}">
                                        <span>{{ $fontItem->shortWeightLabel() }}</span>
                                        <span class="text-muted" dir="ltr">({{ strtoupper(pathinfo($fontItem->file_path, PATHINFO_EXTENSION)) }})</span>
                                        <button type="button"
                                                title="حذف این فایل وزن"
                                                wire:click="deleteFont({{ $fontItem->id }})"
                                                wire:confirm="فایل وزن «{{ $fontItem->shortWeightLabel() }}» حذف شود؟">×</button>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-4 border rounded bg-body-tertiary">
                            <p class="mb-0 small">هنوز فونت سفارشی بارگذاری نشده است. از فرم سمت راست فایل فونت خود را اضافه کنید.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <form wire:submit="saveAssignments" novalidate>
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="card-title mb-1">اعمال فونت و وزن در بخش‌های سایت</h6>
                <p class="text-muted small mb-4">
                    برای هر سرتیتر (H1 تا H6) و سایر بخش‌های سایت می‌توانید فونت و وزن (۱۰۰ تا ۹۰۰) را به‌صورت مستقل انتخاب کنید.
                </p>

                <div class="mb-4">
                    <div class="fw-bold mb-2 pb-1 border-bottom">سرتیترها (Headings — H1 تا H6)</div>
                    <div class="row g-3">
                        @foreach ($this->headingSections as $slot => $section)
                            <div class="col-md-6" wire:key="slot-{{ $slot }}">
                                <div class="font-slot-row">
                                    <div class="fw-semibold mb-2">{{ $section[0] }}</div>
                                    <div class="row g-2">
                                        <div class="col-7">
                                            <label for="slot_{{ $slot }}" class="form-label small text-muted mb-1">فونت</label>
                                            <select id="slot_{{ $slot }}" wire:model="assign.{{ $slot }}" class="form-select form-select-sm">
                                                <option value="">پیش‌فرض سایت (وزیرمتن)</option>
                                                @foreach ($this->fontFamilies as $fam)
                                                    <option value="{{ $fam['rep_id'] }}">{{ $fam['name'] }} ({{ $fam['weight_summary'] }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-5">
                                            <label for="weight_{{ $slot }}" class="form-label small text-muted mb-1">وزن فونت</label>
                                            <select id="weight_{{ $slot }}" wire:model="assignWeight.{{ $slot }}" class="form-select form-select-sm">
                                                <option value="">پیش‌فرض قالب (۸۰۰)</option>
                                                @foreach (\App\Models\SiteFont::ASSIGNABLE_WEIGHTS as $wVal => $wLabel)
                                                    <option value="{{ $wVal }}">{{ $wLabel }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="mb-4">
                    <div class="fw-bold mb-2 pb-1 border-bottom">سایر بخش‌های سایت و پنل</div>
                    <div class="row g-3">
                        @foreach ($this->generalSections as $slot => $section)
                            <div class="col-md-6" wire:key="slot-{{ $slot }}">
                                <div class="font-slot-row">
                                    <div class="fw-semibold mb-2">{{ $section[0] }}</div>
                                    <div class="row g-2">
                                        <div class="col-7">
                                            <label for="slot_{{ $slot }}" class="form-label small text-muted mb-1">فونت</label>
                                            <select id="slot_{{ $slot }}" wire:model="assign.{{ $slot }}" class="form-select form-select-sm">
                                                <option value="">{{ $slot === 'admin' ? 'پیش‌فرض پنل (ایران‌سنس)' : 'پیش‌فرض سایت (وزیرمتن)' }}</option>
                                                @foreach ($this->fontFamilies as $fam)
                                                    <option value="{{ $fam['rep_id'] }}">{{ $fam['name'] }} ({{ $fam['weight_summary'] }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-5">
                                            <label for="weight_{{ $slot }}" class="form-label small text-muted mb-1">وزن فونت</label>
                                            <select id="weight_{{ $slot }}" wire:model="assignWeight.{{ $slot }}" class="form-select form-select-sm">
                                                <option value="">پیش‌فرض قالب</option>
                                                @foreach (\App\Models\SiteFont::ASSIGNABLE_WEIGHTS as $wVal => $wLabel)
                                                    <option value="{{ $wVal }}">{{ $wLabel }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary btn-icon-text"
                            wire:loading.attr="disabled" wire:target="saveAssignments">
                        <span wire:ignore><i class="btn-icon-prepend" data-feather="save"></i></span>
                        <span wire:loading.remove wire:target="saveAssignments">ذخیره تغییرات</span>
                        <span wire:loading wire:target="saveAssignments">در حال ذخیره...</span>
                    </button>

                    <button type="button" class="btn btn-light"
                            wire:click="resetAssignments"
                            wire:confirm="فونت و وزن همه‌ی بخش‌ها به حالت پیش‌فرض برگردد؟"
                            wire:loading.attr="disabled" wire:target="resetAssignments">
                        بازگشت همه به پیش‌فرض
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
