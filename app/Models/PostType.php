<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PostType extends Model
{
    use HasSlug;

    protected $fillable = ['key', 'name', 'slug', 'sort_order'];

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    public static function slugMap(): array
    {
        $fallback = [
            'visual' => 'نگاره‌ها',
            'audio' => 'نواها',
            'video' => 'نماها',
            'poem' => 'سروده‌ها',
        ];

        try {
            return Cache::rememberForever('post_type_slugs', function () use ($fallback) {
                if (! Schema::hasTable('post_types')) {
                    return $fallback;
                }

                $rows = static::orderBy('sort_order')->pluck('slug', 'key')->all();

                return $rows ?: $fallback;
            });
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public static function slugFor(string $key): string
    {
        return static::slugMap()[$key] ?? $key;
    }

    public static function keyBySlug(string $slug): ?string
    {
        $slug = rawurldecode($slug);
        $key = array_search($slug, static::slugMap(), true);

        if ($key !== false) {
            return (string) $key;
        }

        // پشتیبانی از نامک انگلیسی قدیمی به عنوان جایگزین
        return in_array($slug, Post::ARTWORK_TYPES, true) ? $slug : null;
    }

    public static function flushCache(): void
    {
        Cache::forget('post_type_slugs');
    }
}
