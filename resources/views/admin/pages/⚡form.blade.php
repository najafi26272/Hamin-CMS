<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageElement;
use App\Models\PageSection;
use App\PageBuilder\Contracts\ElementDefinition;
use App\PageBuilder\ElementRegistry;
use App\PageBuilder\Support\BlockSettings;
use App\PageBuilder\Support\ElementSettings;
use App\PageBuilder\Support\Field;
use App\PageBuilder\Support\Grid;
use App\PageBuilder\Support\SectionSettings;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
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

    public bool $use_builder = false;

    public bool $is_homepage = false;

    public string $layout = 'default';

    public bool $show_title = true;

    public bool $show_breadcrumb = true;

    public $image = null;

    public bool $removeImage = false;

    public bool $slugTouched = false;

    /** @var array<int, array<string, mixed>> */
    public array $sections = [];

    /** @var array<int, string> */
    public array $initialBuilderImages = [];

    /** @var array<int, string> */
    public array $sessionUploadedImages = [];

    public bool $builderDirty = false;

    public string $panelMode = '';

    public ?string $editingSectionUid = null;

    public string $sectionTitle = '';

    /** @var array<string, mixed> */
    public array $sectionSettings = [];

    public ?string $editingBlockUid = null;

    public string $blockTitle = '';

    public int $blockColSpan = 12;

    /** @var array<string, mixed> */
    public array $blockSettings = [];

    public ?string $targetBlockUid = null;

    public ?string $editingElementUid = null;

    public string $elementTab = 'content';

    public string $elementTitle = '';

    /** @var array<string, mixed> */
    public array $elementData = [];

    /** @var array<string, mixed> */
    public array $elementSettings = [];

    /** @var array<string, mixed> */
    public array $uploads = [];

    /** @var array<string, bool> */
    public array $removedImages = [];

    public string $librarySearch = '';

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
        $this->use_builder = (bool) $page->use_builder;
        $this->is_homepage = (bool) $page->is_homepage;
        $this->layout = $page->layout ?: 'default';
        $this->show_title = $page->showsTitle();
        $this->show_breadcrumb = $page->showsBreadcrumb();
        $this->slugTouched = true;

        $this->hydrateSectionsFromPage($page);
    }

    public function switchEditorMode(string $mode): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $targetBuilder = $mode === 'builder';
        if ($targetBuilder === $this->use_builder) {
            return;
        }

        if (! $targetBuilder && $this->panelMode !== '') {
            $this->closePanel();
        }

        $this->use_builder = $targetBuilder;
        $this->resetValidation('content');
    }

    public function updatedUseBuilder(): void
    {
        if (! $this->use_builder && $this->panelMode !== '') {
            $this->closePanel();
        }

        $this->resetValidation('content');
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

    public function updatedLayout(): void
    {
        if ($this->layout === 'landing') {
            $this->show_title = false;
            $this->show_breadcrumb = false;
        } else {
            $this->show_title = true;
            $this->show_breadcrumb = true;
        }
    }

    public function updatedImage(): void
    {
        $this->removeImage = false;
        $this->validateOnly('image');
    }

    #[Computed]
    public function layoutPresets(): array
    {
        return Grid::presets();
    }

    #[Computed]
    public function spanOptions(): array
    {
        return Grid::spanOptions();
    }

    #[Computed]
    public function groupedLibrary(): array
    {
        $grouped = app(ElementRegistry::class)->groupedByCategory();
        $term = mb_strtolower(trim($this->librarySearch));

        if ($term === '') {
            return $grouped;
        }

        $filtered = [];

        foreach ($grouped as $catKey => $group) {
            $matches = array_values(array_filter($group['elements'], function (ElementDefinition $element) use ($term): bool {
                $haystack = mb_strtolower($element->label().' '.$element->description().' '.$element->key());

                return str_contains($haystack, $term);
            }));

            if ($matches !== []) {
                $filtered[$catKey] = [
                    'label' => $group['label'],
                    'elements' => $matches,
                ];
            }
        }

        return $filtered;
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function editingSection(): ?array
    {
        if ($this->editingSectionUid === null) {
            return null;
        }

        $index = $this->findSectionIndex($this->editingSectionUid);

        return $index !== null ? $this->sections[$index] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function editingBlock(): ?array
    {
        if ($this->editingBlockUid === null) {
            return null;
        }

        $coords = $this->findBlockCoords($this->editingBlockUid);

        return $coords !== null ? $this->sections[$coords[0]]['blocks'][$coords[1]] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function editingElement(): ?array
    {
        if ($this->editingElementUid === null) {
            return null;
        }

        $coords = $this->findElementCoords($this->editingElementUid);

        return $coords !== null ? $this->sections[$coords[0]]['blocks'][$coords[1]]['elements'][$coords[2]] : null;
    }

    #[Computed]
    public function editingDefinition(): ?ElementDefinition
    {
        $element = $this->editingElement;
        if (! $element) {
            return null;
        }

        return app(ElementRegistry::class)->get((string) ($element['type'] ?? ''));
    }

    #[Computed]
    public function sectionSettingsSchema(): array
    {
        return SectionSettings::schema();
    }

    #[Computed]
    public function blockSettingsSchema(): array
    {
        return BlockSettings::schema();
    }

    #[Computed]
    public function elementSettingsSchema(): array
    {
        return ElementSettings::schema();
    }

    public function closePanel(): void
    {
        $this->panelMode = '';
        $this->editingSectionUid = null;
        $this->sectionTitle = '';
        $this->sectionSettings = [];
        $this->editingBlockUid = null;
        $this->blockTitle = '';
        $this->blockColSpan = 12;
        $this->blockSettings = [];
        $this->targetBlockUid = null;
        $this->editingElementUid = null;
        $this->elementTab = 'content';
        $this->elementTitle = '';
        $this->elementData = [];
        $this->elementSettings = [];
        $this->uploads = [];
        $this->removedImages = [];
        $this->librarySearch = '';
        $this->resetBuilderValidation();
        $this->clearInspectorComputed();
    }

    public function openAddSection(): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $this->closePanel();
        $this->panelMode = 'add_section';
    }

    public function addSection(string $presetKey): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $preset = Grid::preset($presetKey);
        if (! $preset) {
            $this->dispatch('notify', type: 'error', message: 'الگوی چیدمان انتخاب‌شده معتبر نیست.');

            return;
        }

        $settings = SectionSettings::defaults();
        if ($preset['equal_cols'] === 5) {
            $settings['equal_cols'] = '5';
        }

        $blocks = [];
        foreach ($preset['spans'] as $span) {
            $blocks[] = [
                'uid' => $this->makeUid('blk'),
                'id' => null,
                'title' => null,
                'col_span' => Grid::clampSpan((int) $span),
                'settings' => BlockSettings::defaults(),
                'is_active' => true,
                'elements' => [],
            ];
        }

        $this->sections[] = [
            'uid' => $this->makeUid('sec'),
            'id' => null,
            'title' => null,
            'settings' => SectionSettings::normalize($settings),
            'is_active' => true,
            'blocks' => $blocks,
        ];

        $this->use_builder = true;
        $this->builderDirty = true;
        $this->closePanel();
        $this->dispatch('notify', type: 'success', message: 'سکشن «'.$preset['label'].'» اضافه شد.');
    }

    public function openEditSection(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($uid);
        if ($index === null) {
            $this->dispatch('notify', type: 'error', message: 'سکشن مورد نظر پیدا نشد.');

            return;
        }

        $section = $this->sections[$index];
        $this->closePanel();
        $this->editingSectionUid = $section['uid'];
        $this->sectionTitle = (string) ($section['title'] ?? '');
        $this->sectionSettings = SectionSettings::normalize(is_array($section['settings'] ?? null) ? $section['settings'] : []);
        $this->panelMode = 'edit_section';
    }

    public function saveSection(): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->editingSectionUid !== null ? $this->findSectionIndex($this->editingSectionUid) : null;
        if ($index === null) {
            $this->dispatch('notify', type: 'error', message: 'سکشنی برای ذخیره انتخاب نشده است.');

            return;
        }

        $rules = array_merge(
            ['sectionTitle' => ['nullable', 'string', 'max:190']],
            SectionSettings::validationRules('sectionSettings'),
        );
        $attributes = array_merge(
            ['sectionTitle' => 'عنوان داخلی سکشن'],
            SectionSettings::validationAttributes('sectionSettings'),
        );

        try {
            $this->validate($rules, $this->messages(), $attributes);
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای تنظیمات سکشن را بررسی کنید.');
            throw $e;
        }

        $normalized = SectionSettings::normalize($this->sectionSettings);
        $this->sections[$index]['title'] = trim($this->sectionTitle) !== '' ? trim($this->sectionTitle) : null;
        $this->sections[$index]['settings'] = $normalized;
        $this->builderDirty = true;

        $this->closePanel();
        $this->dispatch('notify', type: 'success', message: 'تنظیمات سکشن اعمال شد.');
    }

    public function applySectionPreset(string $sectionUid, string $presetKey): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($sectionUid);
        $preset = Grid::preset($presetKey);
        if ($index === null || ! $preset) {
            return;
        }

        $settings = SectionSettings::normalize(is_array($this->sections[$index]['settings'] ?? null) ? $this->sections[$index]['settings'] : []);
        $settings['equal_cols'] = $preset['equal_cols'] === 5 ? '5' : '';
        $this->sections[$index]['settings'] = $settings;

        $existing = is_array($this->sections[$index]['blocks'] ?? null) ? array_values($this->sections[$index]['blocks']) : [];
        $spans = $preset['spans'];

        foreach ($spans as $bIdx => $span) {
            if (isset($existing[$bIdx])) {
                $blockSettings = BlockSettings::normalize(is_array($existing[$bIdx]['settings'] ?? null) ? $existing[$bIdx]['settings'] : []);
                $blockSettings['col_md'] = '';
                $existing[$bIdx]['col_span'] = Grid::clampSpan((int) $span);
                $existing[$bIdx]['settings'] = $blockSettings;
            } else {
                $existing[] = [
                    'uid' => $this->makeUid('blk'),
                    'id' => null,
                    'title' => null,
                    'col_span' => Grid::clampSpan((int) $span),
                    'settings' => BlockSettings::defaults(),
                    'is_active' => true,
                    'elements' => [],
                ];
            }
        }

        $this->sections[$index]['blocks'] = $existing;
        $this->builderDirty = true;

        if ($this->editingSectionUid === $sectionUid) {
            $this->sectionSettings = $settings;
        }

        $this->clearInspectorComputed();
        $hadExtraBlocks = count($existing) > count($spans);
        $this->dispatch(
            'notify',
            type: 'success',
            message: $hadExtraBlocks
                ? 'چیدمان تغییر کرد؛ بلوک‌های اضافی برای حفظ محتوا حذف نشدند و در سطر بعد قرار گرفتند.'
                : 'چیدمان ستون‌های سکشن به‌روزرسانی شد.'
        );
    }

    public function toggleSectionActive(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($uid);
        if ($index === null) {
            return;
        }

        $this->sections[$index]['is_active'] = ! (bool) ($this->sections[$index]['is_active'] ?? true);
        $this->builderDirty = true;
    }

    public function duplicateSection(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($uid);
        if ($index === null) {
            return;
        }

        $source = $this->sections[$index];
        $copiedBlocks = [];

        foreach ($source['blocks'] ?? [] as $blk) {
            $copiedElements = [];
            foreach ($blk['elements'] ?? [] as $el) {
                $copiedElements[] = [
                    'uid' => $this->makeUid('el'),
                    'id' => null,
                    'type' => $el['type'],
                    'title' => $el['title'] ?? null,
                    'data' => $el['data'] ?? [],
                    'settings' => $el['settings'] ?? [],
                    'is_active' => (bool) ($el['is_active'] ?? true),
                ];
            }

            $copiedBlocks[] = [
                'uid' => $this->makeUid('blk'),
                'id' => null,
                'title' => $blk['title'] ?? null,
                'col_span' => Grid::clampSpan((int) ($blk['col_span'] ?? 12)),
                'settings' => $blk['settings'] ?? [],
                'is_active' => (bool) ($blk['is_active'] ?? true),
                'elements' => $copiedElements,
            ];
        }

        $copy = [
            'uid' => $this->makeUid('sec'),
            'id' => null,
            'title' => filled($source['title'] ?? null) ? $source['title'].' (کپی)' : null,
            'settings' => $source['settings'] ?? [],
            'is_active' => (bool) ($source['is_active'] ?? true),
            'blocks' => $copiedBlocks,
        ];

        array_splice($this->sections, $index + 1, 0, [$copy]);
        $this->sections = array_values($this->sections);
        $this->builderDirty = true;
        $this->dispatch('notify', type: 'success', message: 'سکشن همراه با تمام بلوک‌ها و المنت‌های آن کپی شد.');
    }

    public function deleteSection(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($uid);
        if ($index === null) {
            return;
        }

        $section = $this->sections[$index];
        $deletedBlockUids = [];
        $deletedElementUids = [];

        foreach ($section['blocks'] ?? [] as $blk) {
            $deletedBlockUids[] = $blk['uid'];
            foreach ($blk['elements'] ?? [] as $el) {
                $deletedElementUids[] = $el['uid'];
            }
        }

        unset($this->sections[$index]);
        $this->sections = array_values($this->sections);
        $this->builderDirty = true;

        if (
            $this->editingSectionUid === $uid
            || in_array($this->editingBlockUid, $deletedBlockUids, true)
            || in_array($this->targetBlockUid, $deletedBlockUids, true)
            || in_array($this->editingElementUid, $deletedElementUids, true)
        ) {
            $this->closePanel();
        }

        $this->cleanupUnreferencedSessionUploads();
        $this->dispatch('notify', type: 'success', message: 'سکشن حذف شد.');
    }

    public function moveSection(string $uid, string $direction): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($uid);
        if ($index === null) {
            return;
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if ($targetIndex < 0 || $targetIndex >= count($this->sections)) {
            return;
        }

        [$this->sections[$index], $this->sections[$targetIndex]] = [$this->sections[$targetIndex], $this->sections[$index]];
        $this->sections = array_values($this->sections);
        $this->builderDirty = true;
    }

    /**
     * @param  array<int, string>  $orderedUids
     */
    public function reorderSections(array $orderedUids): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $byUid = [];
        foreach ($this->sections as $sec) {
            $byUid[$sec['uid']] = $sec;
        }

        $reordered = [];
        $placed = [];

        foreach ($orderedUids as $rawUid) {
            $uid = (string) $rawUid;
            if (isset($byUid[$uid]) && ! isset($placed[$uid])) {
                $reordered[] = $byUid[$uid];
                $placed[$uid] = true;
            }
        }

        foreach ($this->sections as $sec) {
            if (! isset($placed[$sec['uid']])) {
                $reordered[] = $sec;
            }
        }

        $this->sections = array_values($reordered);
        $this->builderDirty = true;
    }

    public function addBlockToSection(string $sectionUid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $index = $this->findSectionIndex($sectionUid);
        if ($index === null) {
            return;
        }

        $blocks = is_array($this->sections[$index]['blocks'] ?? null) ? $this->sections[$index]['blocks'] : [];
        $existingSum = 0;
        foreach ($blocks as $blk) {
            $existingSum += Grid::clampSpan((int) ($blk['col_span'] ?? 12));
        }

        $remainder = 12 - ($existingSum % 12);
        $suggestedSpan = ($remainder > 0 && $remainder < 12) ? $remainder : 6;
        if ((string) ($this->sections[$index]['settings']['equal_cols'] ?? '') === '5') {
            $suggestedSpan = 2;
        }

        $this->sections[$index]['blocks'][] = [
            'uid' => $this->makeUid('blk'),
            'id' => null,
            'title' => null,
            'col_span' => Grid::clampSpan($suggestedSpan),
            'settings' => BlockSettings::defaults(),
            'is_active' => true,
            'elements' => [],
        ];

        $this->builderDirty = true;
        $this->dispatch('notify', type: 'success', message: 'بلوک جدید به سکشن اضافه شد.');
    }

    public function openEditBlock(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            $this->dispatch('notify', type: 'error', message: 'بلوک مورد نظر پیدا نشد.');

            return;
        }

        $block = $this->sections[$coords[0]]['blocks'][$coords[1]];
        $this->closePanel();
        $this->editingBlockUid = $block['uid'];
        $this->blockTitle = (string) ($block['title'] ?? '');
        $this->blockColSpan = Grid::clampSpan((int) ($block['col_span'] ?? 12));
        $this->blockSettings = BlockSettings::normalize(is_array($block['settings'] ?? null) ? $block['settings'] : []);
        $this->panelMode = 'edit_block';
    }

    public function saveBlock(): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->editingBlockUid !== null ? $this->findBlockCoords($this->editingBlockUid) : null;
        if ($coords === null) {
            $this->dispatch('notify', type: 'error', message: 'بلوکی برای ذخیره انتخاب نشده است.');

            return;
        }

        $rules = array_merge(
            [
                'blockTitle' => ['nullable', 'string', 'max:190'],
                'blockColSpan' => ['required', 'integer', 'min:1', 'max:12'],
            ],
            BlockSettings::validationRules('blockSettings'),
        );
        $attributes = array_merge(
            [
                'blockTitle' => 'عنوان داخلی بلوک',
                'blockColSpan' => 'عرض در دسکتاپ',
            ],
            BlockSettings::validationAttributes('blockSettings'),
        );

        try {
            $this->validate($rules, $this->messages(), $attributes);
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای تنظیمات بلوک را بررسی کنید.');
            throw $e;
        }

        $normalized = BlockSettings::normalize($this->blockSettings);
        $this->sections[$coords[0]]['blocks'][$coords[1]]['title'] = trim($this->blockTitle) !== '' ? trim($this->blockTitle) : null;
        $this->sections[$coords[0]]['blocks'][$coords[1]]['col_span'] = Grid::clampSpan((int) $this->blockColSpan);
        $this->sections[$coords[0]]['blocks'][$coords[1]]['settings'] = $normalized;
        $this->builderDirty = true;

        $this->closePanel();
        $this->dispatch('notify', type: 'success', message: 'تنظیمات بلوک اعمال شد.');
    }

    public function updateBlockSpan(string $uid, int $span): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            return;
        }

        $clamped = Grid::clampSpan($span);
        $this->sections[$coords[0]]['blocks'][$coords[1]]['col_span'] = $clamped;
        $this->builderDirty = true;

        if ($this->editingBlockUid === $uid) {
            $this->blockColSpan = $clamped;
        }

        $this->clearInspectorComputed();
    }

    public function toggleBlockActive(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            return;
        }

        $current = (bool) ($this->sections[$coords[0]]['blocks'][$coords[1]]['is_active'] ?? true);
        $this->sections[$coords[0]]['blocks'][$coords[1]]['is_active'] = ! $current;
        $this->builderDirty = true;
    }

    public function duplicateBlock(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx] = $coords;
        $source = $this->sections[$sIdx]['blocks'][$bIdx];

        $copiedElements = [];
        foreach ($source['elements'] ?? [] as $el) {
            $copiedElements[] = [
                'uid' => $this->makeUid('el'),
                'id' => null,
                'type' => $el['type'],
                'title' => $el['title'] ?? null,
                'data' => $el['data'] ?? [],
                'settings' => $el['settings'] ?? [],
                'is_active' => (bool) ($el['is_active'] ?? true),
            ];
        }

        $copy = [
            'uid' => $this->makeUid('blk'),
            'id' => null,
            'title' => filled($source['title'] ?? null) ? $source['title'].' (کپی)' : null,
            'col_span' => Grid::clampSpan((int) ($source['col_span'] ?? 12)),
            'settings' => $source['settings'] ?? [],
            'is_active' => (bool) ($source['is_active'] ?? true),
            'elements' => $copiedElements,
        ];

        array_splice($this->sections[$sIdx]['blocks'], $bIdx + 1, 0, [$copy]);
        $this->sections[$sIdx]['blocks'] = array_values($this->sections[$sIdx]['blocks']);
        $this->builderDirty = true;
        $this->dispatch('notify', type: 'success', message: 'بلوک کپی شد.');
    }

    public function deleteBlock(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx] = $coords;
        $block = $this->sections[$sIdx]['blocks'][$bIdx];
        $deletedElementUids = array_map(fn (array $el): string => (string) $el['uid'], $block['elements'] ?? []);

        unset($this->sections[$sIdx]['blocks'][$bIdx]);
        $this->sections[$sIdx]['blocks'] = array_values($this->sections[$sIdx]['blocks']);
        $this->builderDirty = true;

        if (
            $this->editingBlockUid === $uid
            || $this->targetBlockUid === $uid
            || in_array($this->editingElementUid, $deletedElementUids, true)
        ) {
            $this->closePanel();
        }

        $this->cleanupUnreferencedSessionUploads();
        $this->dispatch('notify', type: 'success', message: 'بلوک حذف شد.');
    }

    public function moveBlock(string $uid, string $direction): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx] = $coords;
        $blocks = $this->sections[$sIdx]['blocks'];
        $targetIndex = $direction === 'up' ? $bIdx - 1 : $bIdx + 1;

        if ($targetIndex < 0 || $targetIndex >= count($blocks)) {
            return;
        }

        [$blocks[$bIdx], $blocks[$targetIndex]] = [$blocks[$targetIndex], $blocks[$bIdx]];
        $this->sections[$sIdx]['blocks'] = array_values($blocks);
        $this->builderDirty = true;
    }

    /**
     * @param  array<int, array{section_uid: string, block_uids: array<int, string>}>  $sectionsMap
     */
    public function syncBlockLayout(array $sectionsMap): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $allBlocksByUid = [];
        $sectionIndexByUid = [];

        foreach ($this->sections as $sIdx => $sec) {
            $sectionIndexByUid[$sec['uid']] = $sIdx;
            foreach ($sec['blocks'] ?? [] as $blk) {
                $allBlocksByUid[$blk['uid']] = $blk;
            }
        }

        $placedBlockUids = [];
        $newBlocksForSection = [];

        foreach ($sectionsMap as $entry) {
            $secUid = (string) ($entry['section_uid'] ?? '');
            if (! isset($sectionIndexByUid[$secUid])) {
                continue;
            }

            $sIdx = $sectionIndexByUid[$secUid];
            $newBlocksForSection[$sIdx] = $newBlocksForSection[$sIdx] ?? [];

            foreach ($entry['block_uids'] ?? [] as $rawBlockUid) {
                $blkUid = (string) $rawBlockUid;
                if (isset($allBlocksByUid[$blkUid]) && ! isset($placedBlockUids[$blkUid])) {
                    $newBlocksForSection[$sIdx][] = $allBlocksByUid[$blkUid];
                    $placedBlockUids[$blkUid] = true;
                }
            }
        }

        foreach ($this->sections as $sIdx => $sec) {
            $rebuilt = $newBlocksForSection[$sIdx] ?? [];
            foreach ($sec['blocks'] ?? [] as $blk) {
                if (! isset($placedBlockUids[$blk['uid']])) {
                    $rebuilt[] = $blk;
                    $placedBlockUids[$blk['uid']] = true;
                }
            }
            $this->sections[$sIdx]['blocks'] = array_values($rebuilt);
        }

        $this->builderDirty = true;
        $this->clearInspectorComputed();
    }

    public function openAddElement(string $blockUid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findBlockCoords($blockUid);
        if ($coords === null) {
            $this->dispatch('notify', type: 'error', message: 'بلوک مورد نظر پیدا نشد.');

            return;
        }

        $block = $this->sections[$coords[0]]['blocks'][$coords[1]];
        if (! config('page-builder.allow_multiple_elements_per_block', true) && ($block['elements'] ?? []) !== []) {
            $this->dispatch('notify', type: 'error', message: 'هر بلوک فقط می‌تواند یک المنت داشته باشد.');

            return;
        }

        $this->closePanel();
        $this->targetBlockUid = $block['uid'];
        $this->panelMode = 'add_element';
    }

    public function addElement(string $type): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->targetBlockUid !== null ? $this->findBlockCoords($this->targetBlockUid) : null;
        if ($coords === null) {
            $this->dispatch('notify', type: 'error', message: 'ابتدا بلوک مقصد را انتخاب کنید.');

            return;
        }

        [$sIdx, $bIdx] = $coords;
        if (! config('page-builder.allow_multiple_elements_per_block', true) && ($this->sections[$sIdx]['blocks'][$bIdx]['elements'] ?? []) !== []) {
            $this->dispatch('notify', type: 'error', message: 'هر بلوک فقط می‌تواند یک المنت داشته باشد.');

            return;
        }

        $definition = app(ElementRegistry::class)->get($type);
        if (! $definition) {
            $this->dispatch('notify', type: 'error', message: 'نوع المنت انتخاب‌شده معتبر نیست.');

            return;
        }

        $elementUid = $this->makeUid('el');
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'][] = [
            'uid' => $elementUid,
            'id' => null,
            'type' => $definition->key(),
            'title' => null,
            'data' => $definition->defaults(),
            'settings' => $definition->defaultSettings(),
            'is_active' => true,
        ];

        $this->builderDirty = true;
        $this->openEditElement($elementUid);
        $this->dispatch('notify', type: 'success', message: 'المنت «'.$definition->label().'» اضافه شد.');
    }

    public function openEditElement(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findElementCoords($uid);
        if ($coords === null) {
            $this->dispatch('notify', type: 'error', message: 'المنت مورد نظر پیدا نشد.');

            return;
        }

        $element = $this->sections[$coords[0]]['blocks'][$coords[1]]['elements'][$coords[2]];
        $definition = app(ElementRegistry::class)->get((string) ($element['type'] ?? ''));
        $rawData = is_array($element['data'] ?? null) ? $element['data'] : [];
        $rawSettings = is_array($element['settings'] ?? null)
            ? $element['settings']
            : ($definition ? $definition->defaultSettings() : []);

        $this->closePanel();
        $this->editingElementUid = $element['uid'];
        $this->elementTab = 'content';
        $this->elementTitle = (string) ($element['title'] ?? '');
        $this->elementData = $definition ? $definition->normalizeData($rawData) : $rawData;
        $this->elementSettings = ElementSettings::normalize($rawSettings);
        $this->panelMode = 'edit_element';
    }

    public function saveElement(): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->editingElementUid !== null ? $this->findElementCoords($this->editingElementUid) : null;
        $definition = $this->editingDefinition;

        if ($coords === null || ! $definition) {
            $this->dispatch('notify', type: 'error', message: 'المنتی برای ذخیره انتخاب نشده است.');

            return;
        }

        $maxImageKb = (int) config('page-builder.max_image_kb', 4096);
        $rules = array_merge(
            ['elementTitle' => ['nullable', 'string', 'max:190']],
            $definition->validationRules('elementData'),
            ElementSettings::validationRules('elementSettings'),
        );

        $attributes = array_merge(
            ['elementTitle' => 'عنوان داخلی المنت'],
            $definition->validationAttributes('elementData'),
            ElementSettings::validationAttributes('elementSettings'),
        );

        foreach ($this->uploads as $uploadKey => $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $rules["uploads.{$uploadKey}"] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxImageKb];
                $attributes["uploads.{$uploadKey}"] = 'تصویر';
            }
        }

        $dataSnapshot = $this->elementData;
        foreach ($definition->schema() as $field) {
            if (! $field->isVisibleFor($dataSnapshot)) {
                continue;
            }
            if ($field->type === 'image' && $field->required) {
                $hasUpload = ($this->uploads[$field->name] ?? null) instanceof TemporaryUploadedFile;
                $isRemoved = ! empty($this->removedImages[$field->name]);
                $hasStored = is_string($dataSnapshot[$field->name] ?? null) && trim($dataSnapshot[$field->name]) !== '';
                if ($hasUpload) {
                    $rules["elementData.{$field->name}"] = ['nullable', 'string', 'max:500'];
                } elseif ($isRemoved || ! $hasStored) {
                    $rules["elementData.{$field->name}"] = ['required', 'string', 'max:500'];
                }
            } elseif ($field->type === 'repeater' && is_array($dataSnapshot[$field->name] ?? null)) {
                foreach ($dataSnapshot[$field->name] as $rowIndex => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    foreach ($field->fields as $subField) {
                        if ($subField->type !== 'image' || ! $subField->required) {
                            continue;
                        }
                        $uploadKey = $field->name.'__'.$rowIndex.'__'.$subField->name;
                        $hasUpload = ($this->uploads[$uploadKey] ?? null) instanceof TemporaryUploadedFile;
                        $isRemoved = ! empty($this->removedImages[$uploadKey]);
                        $hasStored = is_string($row[$subField->name] ?? null) && trim($row[$subField->name]) !== '';
                        if ($hasUpload) {
                            $rules["elementData.{$field->name}.{$rowIndex}.{$subField->name}"] = ['nullable', 'string', 'max:500'];
                        } elseif ($isRemoved || ! $hasStored) {
                            $rules["elementData.{$field->name}.{$rowIndex}.{$subField->name}"] = ['required', 'string', 'max:500'];
                        }
                    }
                }
            }
        }

        try {
            $this->validate($rules, $this->messages(), $attributes);
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم المنت را بررسی کنید.');
            throw $e;
        }

        $data = $this->elementData;
        $disk = (string) config('page-builder.disk', 'public');
        $uploadDir = trim((string) config('page-builder.upload_directory', 'page-builder'), '/');

        foreach ($definition->schema() as $field) {
            if ($field->type === 'image') {
                $data[$field->name] = $this->processImageField($field->name, $data[$field->name] ?? null, $disk, $uploadDir);
            } elseif ($field->type === 'repeater' && is_array($data[$field->name] ?? null)) {
                foreach ($data[$field->name] as $rowIndex => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    foreach ($field->fields as $subField) {
                        if ($subField->type === 'image') {
                            $key = $field->name.'__'.$rowIndex.'__'.$subField->name;
                            $data[$field->name][$rowIndex][$subField->name] = $this->processImageField(
                                $key,
                                $row[$subField->name] ?? null,
                                $disk,
                                $uploadDir
                            );
                        }
                    }
                }
            }
        }

        $normalizedData = $definition->normalizeData($data);
        $normalizedSettings = ElementSettings::normalize($this->elementSettings);

        [$sIdx, $bIdx, $eIdx] = $coords;
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]['title'] = trim($this->elementTitle) !== '' ? trim($this->elementTitle) : null;
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]['data'] = $normalizedData;
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]['settings'] = $normalizedSettings;
        $this->builderDirty = true;

        $this->cleanupUnreferencedSessionUploads();
        $this->closePanel();
        $this->dispatch('notify', type: 'success', message: 'تغییرات المنت اعمال شد.');
    }

    public function toggleElementActive(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findElementCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx, $eIdx] = $coords;
        $current = (bool) ($this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]['is_active'] ?? true);
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]['is_active'] = ! $current;
        $this->builderDirty = true;
    }

    public function duplicateElement(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findElementCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx, $eIdx] = $coords;
        $source = $this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx];
        $copyUid = $this->makeUid('el');

        $copy = [
            'uid' => $copyUid,
            'id' => null,
            'type' => $source['type'],
            'title' => filled($source['title'] ?? null) ? $source['title'].' (کپی)' : null,
            'data' => $source['data'] ?? [],
            'settings' => $source['settings'] ?? [],
            'is_active' => (bool) ($source['is_active'] ?? true),
        ];

        array_splice($this->sections[$sIdx]['blocks'][$bIdx]['elements'], $eIdx + 1, 0, [$copy]);
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'] = array_values($this->sections[$sIdx]['blocks'][$bIdx]['elements']);
        $this->builderDirty = true;

        $this->openEditElement($copyUid);
        $this->dispatch('notify', type: 'success', message: 'المنت کپی شد.');
    }

    public function deleteElement(string $uid): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findElementCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx, $eIdx] = $coords;
        unset($this->sections[$sIdx]['blocks'][$bIdx]['elements'][$eIdx]);
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'] = array_values($this->sections[$sIdx]['blocks'][$bIdx]['elements']);
        $this->builderDirty = true;

        if ($this->editingElementUid === $uid) {
            $this->closePanel();
        }

        $this->cleanupUnreferencedSessionUploads();
        $this->dispatch('notify', type: 'success', message: 'المنت حذف شد.');
    }

    public function moveElement(string $uid, string $direction): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $coords = $this->findElementCoords($uid);
        if ($coords === null) {
            return;
        }

        [$sIdx, $bIdx, $eIdx] = $coords;
        $elements = $this->sections[$sIdx]['blocks'][$bIdx]['elements'];
        $targetIndex = $direction === 'up' ? $eIdx - 1 : $eIdx + 1;

        if ($targetIndex < 0 || $targetIndex >= count($elements)) {
            return;
        }

        [$elements[$eIdx], $elements[$targetIndex]] = [$elements[$targetIndex], $elements[$eIdx]];
        $this->sections[$sIdx]['blocks'][$bIdx]['elements'] = array_values($elements);
        $this->builderDirty = true;
    }

    /**
     * @param  array<int, array{block_uid: string, element_uids: array<int, string>}>  $blocksMap
     */
    public function syncElementOrder(array $blocksMap): void
    {
        if (! $this->authorizeManagePages()) {
            return;
        }

        $allElementsByUid = [];
        $blockCoordsByUid = [];

        foreach ($this->sections as $sIdx => $sec) {
            foreach ($sec['blocks'] ?? [] as $bIdx => $blk) {
                $blockCoordsByUid[$blk['uid']] = [$sIdx, $bIdx];
                foreach ($blk['elements'] ?? [] as $el) {
                    $allElementsByUid[$el['uid']] = $el;
                }
            }
        }

        $placedElementUids = [];
        $newElementsForBlock = [];

        foreach ($blocksMap as $entry) {
            $blkUid = (string) ($entry['block_uid'] ?? '');
            if (! isset($blockCoordsByUid[$blkUid])) {
                continue;
            }

            $newElementsForBlock[$blkUid] = $newElementsForBlock[$blkUid] ?? [];
            foreach ($entry['element_uids'] ?? [] as $rawElementUid) {
                $elUid = (string) $rawElementUid;
                if (isset($allElementsByUid[$elUid]) && ! isset($placedElementUids[$elUid])) {
                    $newElementsForBlock[$blkUid][] = $allElementsByUid[$elUid];
                    $placedElementUids[$elUid] = true;
                }
            }
        }

        foreach ($this->sections as $sIdx => $sec) {
            foreach ($sec['blocks'] ?? [] as $bIdx => $blk) {
                $blkUid = $blk['uid'];
                $rebuilt = $newElementsForBlock[$blkUid] ?? [];
                foreach ($blk['elements'] ?? [] as $el) {
                    if (! isset($placedElementUids[$el['uid']])) {
                        $rebuilt[] = $el;
                        $placedElementUids[$el['uid']] = true;
                    }
                }
                $this->sections[$sIdx]['blocks'][$bIdx]['elements'] = array_values($rebuilt);
            }
        }

        $this->builderDirty = true;
        $this->clearInspectorComputed();
    }

    public function addRepeaterItem(string $fieldName): void
    {
        $definition = $this->editingDefinition;
        if (! $definition) {
            return;
        }

        $field = collect($definition->schema())->first(fn (Field $f): bool => $f->name === $fieldName && $f->type === 'repeater');
        if (! $field) {
            return;
        }

        $item = [];
        foreach ($field->fields as $subField) {
            $item[$subField->name] = $subField->default;
        }

        $rows = is_array($this->elementData[$fieldName] ?? null) ? $this->elementData[$fieldName] : [];
        $rows[] = $item;
        $this->elementData[$fieldName] = $rows;
    }

    public function removeRepeaterItem(string $fieldName, int $index): void
    {
        $rows = is_array($this->elementData[$fieldName] ?? null) ? $this->elementData[$fieldName] : [];
        if (! array_key_exists($index, $rows)) {
            return;
        }

        unset($rows[$index]);
        $this->elementData[$fieldName] = array_values($rows);

        $this->uploads = $this->remapRepeaterKeysAfterRemove($this->uploads, $fieldName, $index);
        $this->removedImages = $this->remapRepeaterKeysAfterRemove($this->removedImages, $fieldName, $index);
    }

    public function moveRepeaterItem(string $fieldName, int $index, string $direction): void
    {
        $rows = is_array($this->elementData[$fieldName] ?? null) ? $this->elementData[$fieldName] : [];
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if (! array_key_exists($index, $rows) || ! array_key_exists($target, $rows)) {
            return;
        }

        [$rows[$index], $rows[$target]] = [$rows[$target], $rows[$index]];
        $this->elementData[$fieldName] = array_values($rows);

        $this->uploads = $this->swapRepeaterKeys($this->uploads, $fieldName, $index, $target);
        $this->removedImages = $this->swapRepeaterKeys($this->removedImages, $fieldName, $index, $target);
    }

    public function clearElementImage(string $uploadKey, string $dataPath): void
    {
        unset($this->uploads[$uploadKey]);
        $this->removedImages[$uploadKey] = true;
        data_set($this, $dataPath, null);
    }

    public function previewElementImage(string $uploadKey, ?string $storedPath): ?string
    {
        $uploaded = $this->uploads[$uploadKey] ?? null;

        if ($uploaded instanceof TemporaryUploadedFile && ! $this->getErrorBag()->has('uploads.'.$uploadKey)) {
            return 'data:'.$uploaded->getMimeType().';base64,'.base64_encode($uploaded->get());
        }

        if (! empty($this->removedImages[$uploadKey])) {
            return null;
        }

        if (is_string($storedPath) && trim($storedPath) !== '') {
            $disk = (string) config('page-builder.disk', 'public');

            return Storage::disk($disk)->url($storedPath);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $layouts = array_keys(config('page-builder.layouts', ['default' => 'استاندارد', 'landing' => 'آزاد']));

        return [
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'max:190', 'regex:/^[\p{L}\p{N}_]+$/u', Rule::unique('pages', 'slug')->ignore($this->page?->id)],
            'content' => [$this->use_builder ? 'nullable' : 'required', 'string'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'is_active' => ['boolean'],
            'use_builder' => ['boolean'],
            'is_homepage' => ['boolean'],
            'layout' => ['required', 'string', Rule::in($layouts)],
            'show_title' => ['boolean'],
            'show_breadcrumb' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'required' => ':attribute را وارد کنید.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'min' => ':attribute نباید کمتر از :min باشد.',
            'in' => 'مقدار انتخاب‌شده برای :attribute معتبر نیست.',
            'regex' => 'فرمت :attribute معتبر نیست.',
            'unique' => 'این :attribute قبلا ثبت شده است.',
            'slug.regex' => 'slug فقط می‌تواند شامل حروف، عدد و _ باشد.',
            'image' => 'فایل انتخاب‌شده باید تصویر باشد.',
            'mimes' => 'فرمت تصویر باید jpg، png یا webp باشد.',
            'image.image' => 'فایل تصویر باید تصویر باشد.',
            'image.mimes' => 'فرمت تصویر باید jpg، png یا webp باشد.',
            'image.max' => 'حجم تصویر نباید بیشتر از ۴ مگابایت باشد.',
            'integer' => ':attribute باید عدد صحیح باشد.',
        ];
    }

    /**
     * @return array<string, string>
     */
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
        if (! $this->authorizeManagePages()) {
            return null;
        }

        $this->slug = Page::makeSlug($this->slug);

        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('notify', type: 'error', message: 'لطفا خطاهای فرم را بررسی کنید.');
            throw $e;
        }

        $settings = is_array($this->page?->settings) ? $this->page->settings : [];
        $settings['show_title'] = $this->show_title;
        $settings['show_breadcrumb'] = $this->show_breadcrumb;

        $data = [
            'title' => trim($this->title),
            'slug' => $this->slug,
            'content' => HtmlSanitizer::clean($this->content) ?: null,
            'meta_description' => trim($this->meta_description) ?: null,
            'is_active' => $this->is_active,
            'use_builder' => $this->use_builder,
            'is_homepage' => $this->is_homepage,
            'layout' => $this->layout,
            'settings' => $settings,
        ];

        $oldImage = null;
        $createdPage = null;

        try {
            if ($this->image instanceof TemporaryUploadedFile) {
                $data['image'] = $this->image->storeAs(
                    'pages',
                    $this->uniqueUploadFileName($this->image, 'page'),
                    ['disk' => 'public']
                );
                $oldImage = $this->page?->image;
            } elseif ($this->removeImage && $this->page?->image) {
                $data['image'] = null;
                $oldImage = $this->page->image;
            }

            DB::transaction(function () use ($data, &$createdPage): void {
                if ($this->is_homepage) {
                    Page::query()
                        ->when($this->page, fn ($q) => $q->whereKeyNot($this->page->id))
                        ->where('is_homepage', true)
                        ->update(['is_homepage' => false]);
                }

                if ($this->page) {
                    $this->page->update($data);
                    $targetPage = $this->page;
                } else {
                    $createdPage = Page::create($data + ['user_id' => auth()->id()]);
                    $targetPage = $createdPage;
                }

                $this->syncBuilderStructure($targetPage);
            });

            if ($oldImage) {
                Storage::disk('public')->delete($oldImage);
            }

            $currentImages = $this->collectCurrentBuilderImages();
            $staleCandidates = array_values(array_diff(
                array_unique(array_merge($this->initialBuilderImages, $this->sessionUploadedImages)),
                $currentImages
            ));
            PageElement::deleteUnreferencedImages($staleCandidates);
            $this->initialBuilderImages = $currentImages;
            $this->sessionUploadedImages = [];
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('notify', type: 'error', message: 'ذخیره اطلاعات با خطا مواجه شد. دوباره تلاش کنید.');

            return null;
        }

        if ($this->page) {
            $this->page->refresh();
            $this->hydrateSectionsFromPage($this->page);
            $this->reset('image', 'removeImage');
            $this->closePanel();
            $this->dispatch('notify', type: 'success', message: 'برگه با موفقیت ویرایش شد.');

            return null;
        }

        session()->flash('success', 'برگه جدید با موفقیت ثبت شد.');

        if ($createdPage && $createdPage->usesBuilder()) {
            return $this->redirectRoute('pages.edit', ['page' => $createdPage]);
        }

        return $this->redirectRoute('pages.index');
    }

    private function hydrateSectionsFromPage(Page $page): void
    {
        $models = $page->sections()
            ->with(['blocks.elements'])
            ->get();

        $hydrated = [];

        foreach ($models as $section) {
            $blocks = [];
            foreach ($section->blocks as $block) {
                $elements = [];
                foreach ($block->elements as $element) {
                    $elements[] = [
                        'uid' => 'el_'.$element->id,
                        'id' => $element->id,
                        'type' => $element->type,
                        'title' => $element->title,
                        'data' => $element->resolvedData(),
                        'settings' => $element->resolvedSettings(),
                        'is_active' => (bool) $element->is_active,
                    ];
                }

                $blocks[] = [
                    'uid' => 'blk_'.$block->id,
                    'id' => $block->id,
                    'title' => $block->title,
                    'col_span' => Grid::clampSpan((int) $block->col_span),
                    'settings' => $block->resolvedSettings(),
                    'is_active' => (bool) $block->is_active,
                    'elements' => $elements,
                ];
            }

            $hydrated[] = [
                'uid' => 'sec_'.$section->id,
                'id' => $section->id,
                'title' => $section->title,
                'settings' => $section->resolvedSettings(),
                'is_active' => (bool) $section->is_active,
                'blocks' => $blocks,
            ];
        }

        $this->sections = $hydrated;
        $this->initialBuilderImages = $this->collectCurrentBuilderImages();
        $this->builderDirty = false;
    }

    private function syncBuilderStructure(Page $page): void
    {
        $existingSectionIds = $page->sections()->pluck('id')->all();
        $existingBlockIds = $existingSectionIds !== []
            ? PageBlock::query()->whereIn('section_id', $existingSectionIds)->pluck('id')->all()
            : [];
        $existingElementIds = $existingBlockIds !== []
            ? PageElement::query()->whereIn('block_id', $existingBlockIds)->pluck('id')->all()
            : [];

        $existingSectionMap = array_fill_keys($existingSectionIds, true);
        $existingBlockMap = array_fill_keys($existingBlockIds, true);
        $existingElementMap = array_fill_keys($existingElementIds, true);

        $keptSectionIds = [];
        $keptBlockIds = [];
        $keptElementIds = [];
        $registry = app(ElementRegistry::class);

        foreach (array_values($this->sections) as $sIndex => $sectionData) {
            $sectionPayload = [
                'title' => filled($sectionData['title'] ?? null) ? trim((string) $sectionData['title']) : null,
                'settings' => SectionSettings::normalize(is_array($sectionData['settings'] ?? null) ? $sectionData['settings'] : []),
                'sort_order' => $sIndex + 1,
                'is_active' => (bool) ($sectionData['is_active'] ?? true),
            ];

            $secId = isset($sectionData['id']) ? (int) $sectionData['id'] : 0;
            if ($secId > 0 && isset($existingSectionMap[$secId])) {
                PageSection::whereKey($secId)->update($sectionPayload);
                $sectionId = $secId;
            } else {
                $createdSection = $page->sections()->create($sectionPayload);
                $sectionId = $createdSection->id;
            }
            $keptSectionIds[] = $sectionId;

            $blocks = is_array($sectionData['blocks'] ?? null) ? array_values($sectionData['blocks']) : [];
            foreach ($blocks as $bIndex => $blockData) {
                $blockPayload = [
                    'section_id' => $sectionId,
                    'title' => filled($blockData['title'] ?? null) ? trim((string) $blockData['title']) : null,
                    'col_span' => Grid::clampSpan((int) ($blockData['col_span'] ?? 12)),
                    'settings' => BlockSettings::normalize(is_array($blockData['settings'] ?? null) ? $blockData['settings'] : []),
                    'sort_order' => $bIndex + 1,
                    'is_active' => (bool) ($blockData['is_active'] ?? true),
                ];

                $blkId = isset($blockData['id']) ? (int) $blockData['id'] : 0;
                if ($blkId > 0 && isset($existingBlockMap[$blkId])) {
                    PageBlock::whereKey($blkId)->update($blockPayload);
                    $blockId = $blkId;
                } else {
                    $createdBlock = PageBlock::create($blockPayload);
                    $blockId = $createdBlock->id;
                }
                $keptBlockIds[] = $blockId;

                $elements = is_array($blockData['elements'] ?? null) ? array_values($blockData['elements']) : [];
                foreach ($elements as $eIndex => $elementData) {
                    $type = (string) ($elementData['type'] ?? '');
                    $def = $registry->get($type);
                    $rawData = is_array($elementData['data'] ?? null) ? $elementData['data'] : [];
                    $rawSettings = is_array($elementData['settings'] ?? null) ? $elementData['settings'] : [];

                    $elementPayload = [
                        'block_id' => $blockId,
                        'type' => $type,
                        'title' => filled($elementData['title'] ?? null) ? trim((string) $elementData['title']) : null,
                        'data' => $def ? $def->normalizeData($rawData) : $rawData,
                        'settings' => ElementSettings::normalize($rawSettings),
                        'sort_order' => $eIndex + 1,
                        'is_active' => (bool) ($elementData['is_active'] ?? true),
                    ];

                    $elId = isset($elementData['id']) ? (int) $elementData['id'] : 0;
                    if ($elId > 0 && isset($existingElementMap[$elId])) {
                        PageElement::whereKey($elId)->update($elementPayload);
                        $elementId = $elId;
                    } else {
                        $createdElement = PageElement::create($elementPayload);
                        $elementId = $createdElement->id;
                    }
                    $keptElementIds[] = $elementId;
                }
            }
        }

        // حذف موارد حذف‌شده بعد از انتقال بلوک‌ها/المنت‌های جابه‌جاشده بین سکشن‌ها
        $removedElementIds = array_values(array_diff($existingElementIds, $keptElementIds));
        if ($removedElementIds !== []) {
            PageElement::whereIn('id', $removedElementIds)->delete();
        }

        $removedBlockIds = array_values(array_diff($existingBlockIds, $keptBlockIds));
        if ($removedBlockIds !== []) {
            PageBlock::whereIn('id', $removedBlockIds)->delete();
        }

        $removedSectionIds = array_values(array_diff($existingSectionIds, $keptSectionIds));
        if ($removedSectionIds !== []) {
            PageSection::whereIn('id', $removedSectionIds)->delete();
        }
    }

    /**
     * @return array<int, string>
     */
    private function collectCurrentBuilderImages(): array
    {
        $paths = [];
        $registry = app(ElementRegistry::class);

        foreach ($this->sections as $sec) {
            foreach ($sec['blocks'] ?? [] as $blk) {
                foreach ($blk['elements'] ?? [] as $el) {
                    $def = $registry->get((string) ($el['type'] ?? ''));
                    if ($def) {
                        $rawData = is_array($el['data'] ?? null) ? $el['data'] : [];
                        $paths = array_merge($paths, $def->extractImagePaths($def->normalizeData($rawData)));
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function cleanupUnreferencedSessionUploads(): void
    {
        if ($this->sessionUploadedImages === []) {
            return;
        }

        $current = array_fill_keys($this->collectCurrentBuilderImages(), true);
        $initial = array_fill_keys($this->initialBuilderImages, true);
        $disk = (string) config('page-builder.disk', 'public');
        $remaining = [];

        foreach ($this->sessionUploadedImages as $path) {
            if (isset($current[$path]) || isset($initial[$path])) {
                $remaining[] = $path;
            } else {
                Storage::disk($disk)->delete($path);
            }
        }

        $this->sessionUploadedImages = array_values(array_unique($remaining));
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    private function remapRepeaterKeysAfterRemove(array $map, string $fieldName, int $removedIndex): array
    {
        $prefix = $fieldName.'__';
        $remapped = [];

        foreach ($map as $key => $value) {
            if (! str_starts_with($key, $prefix)) {
                $remapped[$key] = $value;

                continue;
            }

            $rest = substr($key, strlen($prefix));
            if (! preg_match('/^(\d+)__(.+)$/', $rest, $matches)) {
                $remapped[$key] = $value;

                continue;
            }

            $rowIndex = (int) $matches[1];
            if ($rowIndex === $removedIndex) {
                continue;
            }

            $newIndex = $rowIndex > $removedIndex ? $rowIndex - 1 : $rowIndex;
            $remapped[$prefix.$newIndex.'__'.$matches[2]] = $value;
        }

        return $remapped;
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    private function swapRepeaterKeys(array $map, string $fieldName, int $indexA, int $indexB): array
    {
        $prefix = $fieldName.'__';
        $swapped = [];

        foreach ($map as $key => $value) {
            if (! str_starts_with($key, $prefix)) {
                $swapped[$key] = $value;

                continue;
            }

            $rest = substr($key, strlen($prefix));
            if (! preg_match('/^(\d+)__(.+)$/', $rest, $matches)) {
                $swapped[$key] = $value;

                continue;
            }

            $rowIndex = (int) $matches[1];
            $newIndex = match ($rowIndex) {
                $indexA => $indexB,
                $indexB => $indexA,
                default => $rowIndex,
            };

            $swapped[$prefix.$newIndex.'__'.$matches[2]] = $value;
        }

        return $swapped;
    }

    private function processImageField(string $uploadKey, mixed $existingValue, string $disk, string $uploadDir): ?string
    {
        $uploaded = $this->uploads[$uploadKey] ?? null;

        if ($uploaded instanceof TemporaryUploadedFile) {
            $storedPath = $uploaded->storeAs($uploadDir, $this->uniqueUploadFileName($uploaded, 'element'), ['disk' => $disk]);
            $this->sessionUploadedImages[] = $storedPath;

            return $storedPath;
        }

        if (! empty($this->removedImages[$uploadKey])) {
            return null;
        }

        return is_string($existingValue) && trim($existingValue) !== '' ? trim($existingValue) : null;
    }

    private function uniqueUploadFileName(TemporaryUploadedFile $file, string $fallback = 'page'): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '-', $name), '-_') ?: $fallback;
        $name = Str::limit($name, 80, '');
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension())) ?: 'jpg';

        return $name.'_'.now()->format('YmdHis').'_'.Str::lower(Str::random(4)).'.'.$ext;
    }

    private function makeUid(string $prefix): string
    {
        return $prefix.'_'.Str::lower(Str::random(10));
    }

    private function findSectionIndex(string $uid): ?int
    {
        foreach ($this->sections as $sIdx => $sec) {
            if (($sec['uid'] ?? null) === $uid) {
                return $sIdx;
            }
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function findBlockCoords(string $uid): ?array
    {
        foreach ($this->sections as $sIdx => $sec) {
            foreach ($sec['blocks'] ?? [] as $bIdx => $blk) {
                if (($blk['uid'] ?? null) === $uid) {
                    return [$sIdx, $bIdx];
                }
            }
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function findElementCoords(string $uid): ?array
    {
        foreach ($this->sections as $sIdx => $sec) {
            foreach ($sec['blocks'] ?? [] as $bIdx => $blk) {
                foreach ($blk['elements'] ?? [] as $eIdx => $el) {
                    if (($el['uid'] ?? null) === $uid) {
                        return [$sIdx, $bIdx, $eIdx];
                    }
                }
            }
        }

        return null;
    }

    private function resetBuilderValidation(): void
    {
        foreach (array_keys($this->getErrorBag()->messages()) as $errorKey) {
            if (
                str_starts_with($errorKey, 'section')
                || str_starts_with($errorKey, 'block')
                || str_starts_with($errorKey, 'element')
                || str_starts_with($errorKey, 'uploads.')
            ) {
                $this->resetValidation($errorKey);
            }
        }
    }

    private function clearInspectorComputed(): void
    {
        unset($this->editingSection, $this->editingBlock, $this->editingElement, $this->editingDefinition);
    }

    private function authorizeManagePages(): bool
    {
        if (Gate::denies('manage-pages')) {
            $this->dispatch('notify', type: 'error', message: 'شما دسترسی لازم برای این عملیات را ندارید.');

            return false;
        }

        return true;
    }
};
?>

<div id="page-form-root" class="pb-workspace">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h5 class="mb-0">
                @if ($page)
                    ویرایش برگه: {{ \Illuminate\Support\Str::limit($page->title, 50) }}
                @else
                    ثبت برگه جدید
                @endif
            </h5>

            @if ($page)
                <span class="badge {{ $page->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                    {{ $page->is_active ? 'منتشرشده' : 'غیرفعال' }}
                </span>
            @endif
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            @if ($page)
                @if ($page->is_active)
                    <a href="{{ $page->url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-info">
                        مشاهده برگه در سایت
                    </a>
                @else
                    <a href="{{ route('pages.preview', ['page' => $page]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-warning">
                        پیش‌نمایش برگه (بدون انتشار)
                    </a>
                @endif
            @endif

            <a href="{{ route('pages.index') }}" class="btn btn-sm btn-outline-secondary btn-icon-text">
                <span wire:ignore><i class="btn-icon-prepend" data-feather="arrow-right"></i></span>
                بازگشت به لیست
            </a>
        </div>
    </div>

    <form wire:submit="save" novalidate>
        {{-- بخش ثابت بالای فرم: عنوان، آدرس، سئو، تنظیمات نمایش و تصویر شاخص --}}
        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="card h-100">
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

                        <div class="row g-3 align-items-start">
                            <div class="col-md-7">
                                <label for="meta_description" class="form-label">توضیحات کوتاه (سئو)</label>
                                <textarea id="meta_description" wire:model="meta_description" rows="4"
                                          class="form-control @error('meta_description') is-invalid @enderror"
                                          placeholder="اختیاری — توضیح کوتاه برگه برای موتورهای جستجو"></textarea>
                                @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-md-5">
                                <label class="form-label">تصویر شاخص</label>
                                <label for="image" class="page-thumb-dropzone">
                                    @if ($preview = $this->imagePreview())
                                        <img src="{{ $preview }}" alt="تصویر شاخص">
                                    @else
                                        <span class="text-muted text-center small">
                                            <span wire:ignore class="d-block mb-1"><i data-feather="image"></i></span>
                                            انتخاب تصویر شاخص
                                        </span>
                                    @endif
                                </label>
                                <input type="file" id="image" wire:model="image" accept="image/png,image/jpeg,image/webp" class="d-none">
                                <div wire:loading wire:target="image" class="small text-primary mt-1">در حال بارگذاری...</div>
                                <div class="d-flex justify-content-between align-items-center mt-1">
                                    <span class="text-muted" style="font-size: 11.5px;">jpg، png، webp تا ۴ مگابایت</span>
                                    @if ($this->imagePreview())
                                        <button type="button" wire:click="clearImage" class="btn btn-sm btn-link text-danger p-0">حذف تصویر</button>
                                    @endif
                                </div>
                                @error('image') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-body d-flex flex-column justify-content-between">
                        <div>
                            <h6 class="card-title mb-3">انتشار و تنظیمات نمایش</h6>

                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active" wire:model="is_active">
                                <label class="form-check-label" for="is_active">فعال (قابل مشاهده در سایت)</label>
                            </div>

                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_homepage" wire:model="is_homepage">
                                <label class="form-check-label" for="is_homepage">نمایش به عنوان صفحه اصلی سایت</label>
                            </div>

                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_title" wire:model="show_title">
                                <label class="form-check-label" for="show_title">نمایش عنوان صفحه</label>
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_breadcrumb" wire:model="show_breadcrumb">
                                <label class="form-check-label" for="show_breadcrumb">نمایش مسیر صفحه</label>
                            </div>

                            <div class="mb-3">
                                <label for="layout" class="form-label">قالب نمایش صفحه</label>
                                <select id="layout" wire:model.live="layout" class="form-select @error('layout') is-invalid @enderror">
                                    @foreach (config('page-builder.layouts', []) as $layoutKey => $layoutLabel)
                                        <option value="{{ $layoutKey }}">{{ $layoutLabel }}</option>
                                    @endforeach
                                </select>
                                @error('layout') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="save">{{ $page ? 'ذخیره تغییرات' : 'ثبت برگه' }}</span>
                                <span wire:loading wire:target="save">در حال ذخیره...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- باکس واحد محتوای برگه با دو تب ایجکسی «برگه عادی» و «برگه‌ساز» --}}
        <div class="card pb-content-card">
            <div class="card-header pb-mode-header">
                <div class="pb-mode-tabs" role="tablist" aria-label="نوع محتوای برگه">
                    <button type="button"
                            role="tab"
                            aria-selected="{{ $use_builder ? 'false' : 'true' }}"
                            wire:click="switchEditorMode('classic')"
                            wire:loading.attr="disabled"
                            wire:target="switchEditorMode"
                            class="pb-mode-tab {{ ! $use_builder ? 'is-active' : '' }}">
                        <span wire:ignore class="pb-fi" data-fi="file-text" data-size="16"></span>
                        <span>برگه عادی</span>
                    </button>

                    <button type="button"
                            role="tab"
                            aria-selected="{{ $use_builder ? 'true' : 'false' }}"
                            wire:click="switchEditorMode('builder')"
                            wire:loading.attr="disabled"
                            wire:target="switchEditorMode"
                            class="pb-mode-tab {{ $use_builder ? 'is-active' : '' }}">
                        <span wire:ignore class="pb-fi" data-fi="layers" data-size="16"></span>
                        <span>برگه‌ساز</span>
                        @if (count($sections) > 0)
                            <span class="pb-mode-count">{{ count($sections) }}</span>
                        @endif
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span wire:loading wire:target="switchEditorMode" class="small text-muted">
                        در حال تغییر حالت...
                    </span>

                    @if ($use_builder)
                        @if ($builderDirty)
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle fw-normal">
                                تغییرات ذخیره نشده
                            </span>
                        @endif

                        <button type="button" wire:click="openAddSection" class="btn btn-sm btn-primary">
                            + افزودن سکشن
                        </button>
                    @endif
                </div>
            </div>

            <div class="card-body">
                @if (! $use_builder)
                    <div wire:key="page-mode-classic">
                        <div wire:ignore class="editor-lg">
                            <div id="content-editor" data-pb-richtext="content"></div>
                        </div>
                        @error('content') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                    </div>
                @else
                    <div wire:key="page-mode-builder">
                        @include('admin.pages.partials.builder-canvas')
                    </div>
                @endif
            </div>
        </div>
    </form>

    @include('admin.pages.partials.builder-drawer')
</div>

@assets
<script src="{{ asset('assets/admin/vendors/ckeditor5/ckeditor5.umd.js') }}"></script>
<script src="{{ asset('assets/admin/vendors/ckeditor5/translations/fa.umd.js') }}"></script>
<script src="{{ asset('assets/admin/vendors/sortablejs/Sortable.min.js') }}"></script>
@endassets

@script
<script>
    const root = $wire.$el;
    const activeEditors = new Map();

    const renderIcons = () => {
        if (!window.feather) {
            return;
        }
        root.querySelectorAll('.pb-fi:not([data-done])').forEach((node) => {
            const size = Number(node.dataset.size || 16);
            const icon = window.feather.icons[node.dataset.fi] || window.feather.icons['box'];
            if (icon) {
                node.innerHTML = icon.toSvg({width: size, height: size});
            }
            node.dataset.done = '1';
        });
    };

    const collectBlockLayout = () => {
        return [...root.querySelectorAll('[data-pb-blocks-sortable]')].map((row) => ({
            section_uid: row.dataset.sectionUid,
            block_uids: [...row.querySelectorAll(':scope > [data-block-uid]')].map((el) => el.dataset.blockUid),
        }));
    };

    const collectElementOrder = () => {
        return [...root.querySelectorAll('[data-pb-elements-sortable]')].map((list) => ({
            block_uid: list.dataset.blockUid,
            element_uids: [...list.querySelectorAll(':scope > [data-element-uid]')].map((el) => el.dataset.elementUid),
        }));
    };

    const initSortables = () => {
        if (!window.Sortable) {
            return;
        }

        const sectionsList = root.querySelector('[data-pb-sections-sortable]');
        if (sectionsList && !sectionsList._pbSortable) {
            sectionsList._pbSortable = Sortable.create(sectionsList, {
                handle: '.pb-sec-handle',
                draggable: '.pb-section-card',
                animation: 150,
                ghostClass: 'pb-sortable-ghost',
                onEnd: (evt) => {
                    if (evt.oldIndex === evt.newIndex) {
                        return;
                    }
                    const uids = [...sectionsList.querySelectorAll(':scope > [data-section-uid]')].map((el) => el.dataset.sectionUid);
                    $wire.reorderSections(uids);
                },
            });
        }

        root.querySelectorAll('[data-pb-blocks-sortable]').forEach((row) => {
            if (row._pbSortable) {
                return;
            }
            row._pbSortable = Sortable.create(row, {
                group: 'pb-blocks',
                handle: '.pb-blk-handle',
                draggable: '.pb-canvas-col',
                animation: 150,
                ghostClass: 'pb-sortable-ghost',
                onEnd: (evt) => {
                    if (evt.from === evt.to && evt.oldIndex === evt.newIndex) {
                        return;
                    }
                    $wire.syncBlockLayout(collectBlockLayout());
                },
            });
        });

        root.querySelectorAll('[data-pb-elements-sortable]').forEach((list) => {
            if (list._pbSortable) {
                return;
            }
            list._pbSortable = Sortable.create(list, {
                group: 'pb-elements',
                handle: '.pb-el-handle',
                draggable: '.pb-element-chip',
                animation: 150,
                emptyInsertThreshold: 18,
                ghostClass: 'pb-sortable-ghost',
                onEnd: (evt) => {
                    if (evt.from === evt.to && evt.oldIndex === evt.newIndex) {
                        return;
                    }
                    $wire.syncElementOrder(collectElementOrder());
                },
            });
        });
    };

    const syncRichTextEditors = () => {
        for (const [el, editor] of activeEditors.entries()) {
            if (!document.body.contains(el)) {
                editor.destroy().catch(() => {});
                activeEditors.delete(el);
            }
        }

        if (typeof window.createEditor !== 'function' || typeof window.CKEDITOR === 'undefined') {
            return;
        }

        root.querySelectorAll('[data-pb-richtext]:not([data-pb-ready])').forEach((el) => {
            el.dataset.pbReady = '1';
            const property = el.dataset.pbRichtext;
            window.createEditor(el, $wire, property)
                .then((editor) => {
                    activeEditors.set(el, editor);
                })
                .catch(() => {
                    delete el.dataset.pbReady;
                });
        });
    };

    let syncTimer;
    const scheduleSync = () => {
        clearTimeout(syncTimer);
        syncTimer = setTimeout(() => {
            renderIcons();
            initSortables();
            syncRichTextEditors();
        }, 40);
    };

    new MutationObserver(scheduleSync).observe(root, {childList: true, subtree: true});
    scheduleSync();
</script>
@endscript
