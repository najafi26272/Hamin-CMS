<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasSlug;

    public const DISPLAY_LAYOUTS = [
        'vertical' => 'عمودی',
        'horizontal' => 'افقی',
    ];

    public const DESKTOP_COLUMNS = [
        1 => '۱ ستون',
        2 => '۲ ستون',
        3 => '۳ ستون',
        4 => '۴ ستون',
    ];

    public const MOBILE_COLUMNS = [
        1 => '۱ ستون',
        2 => '۲ ستون',
    ];

    public const DEFAULT_DISPLAY = [
        'layout' => 'vertical',
        'desktop_cols' => 4,
        'mobile_cols' => 2,
        'show_date' => true,
        'show_excerpt' => false,
    ];

    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'display_settings'];

    protected function casts(): array
    {
        return [
            'display_settings' => 'array',
        ];
    }

    /**
     * @return array{layout: string, desktop_cols: int, mobile_cols: int, show_date: bool, show_excerpt: bool}
     */
    public function displaySettings(): array
    {
        $saved = is_array($this->display_settings) ? $this->display_settings : [];
        $layout = in_array($saved['layout'] ?? null, array_keys(self::DISPLAY_LAYOUTS), true)
            ? (string) $saved['layout']
            : self::DEFAULT_DISPLAY['layout'];
        $desktopCols = in_array((int) ($saved['desktop_cols'] ?? 0), array_keys(self::DESKTOP_COLUMNS), true)
            ? (int) $saved['desktop_cols']
            : self::DEFAULT_DISPLAY['desktop_cols'];
        $mobileCols = in_array((int) ($saved['mobile_cols'] ?? 0), array_keys(self::MOBILE_COLUMNS), true)
            ? (int) $saved['mobile_cols']
            : self::DEFAULT_DISPLAY['mobile_cols'];

        return [
            'layout' => $layout,
            'desktop_cols' => $desktopCols,
            'mobile_cols' => $mobileCols,
            'show_date' => array_key_exists('show_date', $saved) ? (bool) $saved['show_date'] : self::DEFAULT_DISPLAY['show_date'],
            'show_excerpt' => array_key_exists('show_excerpt', $saved) ? (bool) $saved['show_excerpt'] : self::DEFAULT_DISPLAY['show_excerpt'],
        ];
    }

    public static function urlFor(string $slug): string
    {
        return url('/'.rawurlencode($slug));
    }

    public function getUrlAttribute(): string
    {
        return self::urlFor($this->slug);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class);
    }

    // لیست درختی برای select: «هنر»، «— نقاشی»، «— — آبرنگ»
    public static function treeOptions(array $excludeIds = []): array
    {
        $grouped = static::orderBy('name')->get(['id', 'name', 'parent_id'])->groupBy('parent_id');
        $options = [];

        $walk = function ($parentId, $depth) use (&$walk, &$options, $grouped, $excludeIds) {
            foreach ($grouped->get($parentId ?? '', []) as $item) {
                if (in_array($item->id, $excludeIds)) {
                    continue;
                }

                $options[] = ['id' => $item->id, 'name' => str_repeat('— ', $depth).$item->name];
                $walk($item->id, $depth + 1);
            }
        };

        $walk(null, 0);

        return $options;
    }

    // شناسه خود دسته و همه زیرمجموعه‌ها (برای فیلتر مطالب)
    public function selfAndDescendantIds(): array
    {
        return [$this->id, ...$this->descendantIds()];
    }

    // شناسه همه زیرمجموعه‌ها (برای جلوگیری از انتخاب زیرمجموعه به عنوان والد)
    public function descendantIds(): array
    {
        $ids = [];
        $current = [$this->id];

        while ($current) {
            $current = static::whereIn('parent_id', $current)->pluck('id')->all();
            $ids = array_merge($ids, $current);
        }

        return $ids;
    }
}
