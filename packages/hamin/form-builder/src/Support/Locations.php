<?php

namespace Hamin\FormBuilder\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * استان و شهر: هر دو در یک جدول (پیش‌فرض states) هستند.
 * parent_id خالی = استان، parent_id پر = شهرِ همان استان.
 */
class Locations
{
    public static function table(): string
    {
        return config('form-builder.locations.table', 'states');
    }

    // استان‌ها: [id => name]
    public static function states(): Collection
    {
        return DB::table(self::table())->whereNull('parent_id')->orderBy('name')->pluck('name', 'id');
    }

    // شهرهای یک استان: [id => name]
    public static function cities(?int $stateId): Collection
    {
        if (! $stateId) {
            return collect();
        }

        return DB::table(self::table())->where('parent_id', $stateId)->orderBy('name')->pluck('name', 'id');
    }

    public static function isState(?int $id): bool
    {
        return $id && DB::table(self::table())->where('id', $id)->whereNull('parent_id')->exists();
    }

    public static function cityBelongsToState(?int $cityId, ?int $stateId): bool
    {
        return $cityId && $stateId
            && DB::table(self::table())->where('id', $cityId)->where('parent_id', $stateId)->exists();
    }

    public static function name(?int $id): ?string
    {
        return $id ? DB::table(self::table())->where('id', $id)->value('name') : null;
    }

    // متن خوانا برای ذخیره در پاسخ و خروجی CSV: «استان، شهر»
    public static function label(?int $stateId, ?int $cityId): string
    {
        return collect([self::name($stateId), self::name($cityId)])->filter()->implode('، ');
    }
}
