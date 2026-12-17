{{-- یک سطر از درخت منو. ورودی‌ها: $item, $isChild, $first, $last --}}
<div class="mm-row {{ $item->is_active ? '' : 'is-inactive' }}">
    <span class="mm-handle" title="برای جابجایی بکشید و رها کنید">
        <span class="fi" data-fi="move" wire:ignore></span>
    </span>

    <span class="mm-icon" @if ($item->icon_color) style="color: {{ $item->icon_color }}" @endif>
        @if ($item->icon)
            <span class="fi" data-fi="{{ $item->icon }}" data-size="18" wire:ignore
                  wire:key="ic-{{ $item->id }}-{{ $item->icon }}"></span>
        @endif
    </span>

    <div class="mm-body">
        <div class="mm-title">
            @if ($item->title)
                {{ $item->title }}
            @else
                <span class="text-muted fw-normal">(فقط آیکن)</span>
            @endif
            @if (! $item->is_active)
                <span class="badge bg-secondary">غیرفعال</span>
            @endif
            @if ($item->target === '_blank')
                <span class="badge bg-info-subtle text-info">تب جدید</span>
            @endif
            @if (! $isChild && $item->children->isNotEmpty())
                <span class="badge bg-primary-subtle text-primary">{{ $item->children->count() }} زیرمنو</span>
            @endif
        </div>
        <div class="mm-meta">
            @if ($item->type === 'url')
                <span dir="ltr">{{ $item->url }}</span>
            @else
                بدون لینک (فقط عنوان)
            @endif
        </div>
    </div>

    <div class="mm-actions">
        <div class="form-check form-switch m-0 me-2" title="{{ $item->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}">
            <input class="form-check-input" type="checkbox" role="switch"
                   @checked($item->is_active) wire:click="toggleActive({{ $item->id }})">
        </div>

        @unless ($isChild)
            <button type="button" class="btn btn-sm btn-outline-primary" wire:click="create({{ $item->id }})"
                    title="افزودن زیرمنو به «{{ $item->label }}»">
                <span class="fi" data-fi="plus" data-size="14" wire:ignore></span>زیرمنو
            </button>
        @endunless

        <button type="button" class="btn btn-sm btn-icon btn-light" title="بالا" wire:click="moveUp({{ $item->id }})"
            @disabled($first)>
            <span class="fi" data-fi="chevron-up" wire:ignore></span>
        </button>
        <button type="button" class="btn btn-sm btn-icon btn-light" title="پایین" wire:click="moveDown({{ $item->id }})"
            @disabled($last)>
            <span class="fi" data-fi="chevron-down" wire:ignore></span>
        </button>
        <button type="button" class="btn btn-sm btn-icon btn-light" title="ویرایش" wire:click="edit({{ $item->id }})">
            <span class="fi" data-fi="edit-2" wire:ignore></span>
        </button>
        <button type="button" class="btn btn-sm btn-icon btn-light text-danger" title="حذف"
                wire:click="delete({{ $item->id }})"
                wire:confirm="{{ (! $isChild && $item->children->isNotEmpty()) ? 'این آیتم '.$item->children->count().' زیرمنو دارد که همراه آن حذف می‌شوند. ادامه می‌دهید؟' : 'این آیتم از منو حذف شود؟' }}">
            <span class="fi" data-fi="trash-2" wire:ignore></span>
        </button>
    </div>
</div>
