<?php

namespace Hamin\FormBuilder\Support;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;

// فیلدهای پایگاه داده‌ای: خواندن مقدار از پروفایل کاربر بر اساس config('form-builder.profile_fields')
class ProfileFields
{
    public static function all(): array
    {
        return config('form-builder.profile_fields', []);
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function exists(string $key): bool
    {
        return self::get($key) !== null;
    }

    // فیلد استان و شهر (دو لیست کشویی)؟
    public static function isLocation(string $key): bool
    {
        return (self::get($key)['input'] ?? null) === 'location';
    }

    // شناسه استان و شهر کاربر: ['state_id' => ..., 'city_id' => ...] (رشته؛ خالی = '')
    public static function locationIds(string $key, ?Authenticatable $user): array
    {
        [$stateColumn, $cityColumn] = array_pad((array) (self::get($key)['attribute'] ?? []), 2, null);

        $read = fn ($column) => $user && $column && data_get($user, $column) ? (string) data_get($user, $column) : '';

        return ['state_id' => $read($stateColumn), 'city_id' => $read($cityColumn)];
    }

    public static function userModel(): string
    {
        return config('form-builder.user_model')
            ?? config('auth.providers.'.config('auth.guards.'.config('auth.defaults.guard').'.provider').'.model')
            ?? \App\Models\User::class;
    }

    // مقدار فیلد پروفایل برای کاربر؛ رشته خالی اگر کاربر یا ستون وجود ندارد
    public static function value(string $key, ?Authenticatable $user): string
    {
        $config = self::get($key);

        if (! $config || ! $user) {
            return '';
        }

        // استان و شهر: متن «استان، شهر»؛ اگر هرکدام خالی باشد ناقص است و رشته خالی برمی‌گردد
        if (self::isLocation($key)) {
            $ids = self::locationIds($key, $user);

            return $ids['state_id'] !== '' && $ids['city_id'] !== ''
                ? Locations::label((int) $ids['state_id'], (int) $ids['city_id'])
                : '';
        }

        $attributes = (array) ($config['attribute'] ?? $key);
        $parts = [];

        foreach ($attributes as $attribute) {
            $value = data_get($user, $attribute);

            if ($value instanceof DateTimeInterface) {
                $value = self::formatDate($value);
            }

            if ($value !== null && $value !== '') {
                $parts[] = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
            }
        }

        return trim(implode(' ', $parts));
    }

    // تاریخ به شمسی (اگر پکیج jalali نصب باشد)، وگرنه میلادی
    private static function formatDate(DateTimeInterface $date): string
    {
        return function_exists('jdate') ? jdate($date)->format('Y/m/d') : $date->format('Y-m-d');
    }
}
