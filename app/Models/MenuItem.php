<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MenuItem extends Model
{
    /** محل‌های نمایش منو؛ برای اضافه کردن منوی جدید فقط همین‌جا یک سطر اضافه کنید. */
    public const LOCATIONS = [
        'main'   => 'منوی اصلی (هدر)',
        'mobile' => 'منوی واکنش‌گرا (موبایل)',
        'footer' => 'منوی فوتر',
    ];

    public const TYPES = [
        'url'  => 'دارای لینک',
        'none' => 'بدون لینک (منوی کشویی)',
    ];

    protected $fillable = [
        'parent_id', 'location', 'title', 'type', 'url',
        'icon', 'icon_color', 'target', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'parent_id'  => 'integer',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    /* ---------- روابط ---------- */

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /* ---------- اسکوپ‌ها ---------- */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /* ---------- لینک آیتم ---------- */

    /** آدرس نهایی آیتم برای استفاده در href */
    protected function href(): Attribute
    {
        return Attribute::get(fn () => ($this->type === 'url' && $this->url) ? $this->url : '#');
    }

    /** نام قابل نمایش: عنوان، و اگر نبود نام آیکن (برای آیتم‌هایی که فقط آیکن دارند) */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->title ?: ($this->icon ?: '—'));
    }

    /** آیا این آیتم مربوط به صفحه‌ای است که کاربر الان در آن است؟ (برای کلاس active) */
    public function isCurrent(): bool
    {
        if ($this->type !== 'url' || ! $this->url
            || str_starts_with($this->url, '#')
            || str_starts_with($this->url, 'mailto:')
            || str_starts_with($this->url, 'tel:')) {
            return false;
        }

        $parts = parse_url($this->url) ?: [];

        if (! empty($parts['host']) && $parts['host'] !== request()->getHost()) {
            return false;
        }

        $path = trim(rawurldecode($parts['path'] ?? ''), '/');
        $currentPath = trim(rawurldecode(request()->path()), '/');
        $onPath = $path === ''
            ? $currentPath === ''
            : ($currentPath === $path || str_starts_with($currentPath, $path.'/'));

        if (! $onPath) {
            return false;
        }

        $cleanQuery = function (array $params): array {
            $out = [];
            foreach ($params as $key => $value) {
                if ($key === 'page' || str_starts_with((string) $key, 'utm_')) {
                    continue;
                }
                if ($value !== '' && $value !== null && ! is_array($value)) {
                    $out[$key] = (string) $value;
                }
            }

            ksort($out);

            return $out;
        };

        parse_str($parts['query'] ?? '', $itemQuery);
        $itemQuery = $cleanQuery($itemQuery);
        $currentQuery = $cleanQuery(request()->query());

        // پارامترهای فیلتر (مثل category یا type) باید دوطرفه هم‌خوان باشند
        return $itemQuery === $currentQuery;
    }

    /* ---------- منوی آماده برای سایت ---------- */

    /**
     * درخت منوی فعال برای نمایش در سایت (کش می‌شود و با هر تغییر خودکار پاک می‌شود).
     *
     * @return Collection<int, MenuItem>  هر آیتم اصلی، زیرمنوهای فعالش را در ->children دارد
     */
    public static function tree(string $location = 'main'): Collection
    {
        // در کش فقط آرایه‌ی ساده ذخیره می‌شود، نه خود مدل‌ها؛ چون نسخه‌های جدید لاراول
        // اجازه‌ی unserialize کردن کلاس‌ها از کش را نمی‌دهند (خطای __PHP_Incomplete_Class).
        $rows = Cache::rememberForever("menu_tree.{$location}", function () use ($location) {
            return static::query()
                ->where('location', $location)
                ->whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->with(['children' => fn ($q) => $q->where('is_active', true)])
                ->get()
                ->map(function (self $item) {
                    $row = $item->getAttributes();
                    $row['children'] = $item->children->map(fn ($child) => $child->getAttributes())->all();

                    return $row;
                })
                ->all();
        });

        return collect($rows)->map(function (array $row) {
            $children = $row['children'] ?? [];
            unset($row['children']);

            return (new static)->newFromBuilder($row)
                ->setRelation('children', static::hydrate($children));
        });
    }

    public static function flushCache(): void
    {
        foreach (array_keys(self::LOCATIONS) as $location) {
            Cache::forget("menu_tree.{$location}");
        }
    }
}
