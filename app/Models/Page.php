<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Page extends Model
{
    use HasSlug, SoftDeletes;

    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'content',
        'image',
        'meta_description',
        'is_active',
        'use_builder',
        'layout',
        'is_homepage',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'use_builder' => 'boolean',
            'is_homepage' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class)->ordered();
    }

    public function activeSections(): HasMany
    {
        return $this->hasMany(PageSection::class)->active()->ordered();
    }

    public function blocks(): HasManyThrough
    {
        return $this->hasManyThrough(
            PageBlock::class,
            PageSection::class,
            'page_id',
            'section_id'
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeHomepage(Builder $query): Builder
    {
        return $query->where('is_homepage', true)->where('is_active', true);
    }

    public function usesBuilder(): bool
    {
        return (bool) $this->use_builder;
    }

    public function showsTitle(): bool
    {
        $settings = is_array($this->settings) ? $this->settings : [];
        if (array_key_exists('show_title', $settings)) {
            return (bool) $settings['show_title'];
        }

        return ($this->layout ?: 'default') !== 'landing';
    }

    public function showsBreadcrumb(): bool
    {
        $settings = is_array($this->settings) ? $this->settings : [];
        if (array_key_exists('show_breadcrumb', $settings)) {
            return (bool) $settings['show_breadcrumb'];
        }

        return ($this->layout ?: 'default') !== 'landing';
    }

    public function getUrlAttribute(): string
    {
        return url('/'.rawurlencode($this->slug));
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    public function excerpt(int $length = 160): string
    {
        if (filled($this->meta_description)) {
            return $this->meta_description;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>'], ' ', (string) $this->content)))));

        return Str::limit($text, $length);
    }
}
