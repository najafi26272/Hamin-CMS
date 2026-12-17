<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;

class SiteFont extends Model
{
    protected $fillable = ['name', 'file_path', 'weight'];

    public const ASSIGNABLE_WEIGHTS = [
        '100' => '۱۰۰ — نازک (Thin)',
        '200' => '۲۰۰ — خیلی سبک (ExtraLight)',
        '300' => '۳۰۰ — سبک (Light)',
        '400' => '۴۰۰ — معمولی (Regular)',
        '500' => '۵۰۰ — متوسط (Medium)',
        '600' => '۶۰۰ — نیمه‌ضخیم (SemiBold)',
        '700' => '۷۰۰ — ضخیم (Bold)',
        '800' => '۸۰۰ — خیلی ضخیم (ExtraBold)',
        '900' => '۹۰۰ — فوق‌ضخیم (Black)',
    ];

    public const WEIGHTS = [
        '100 900' => 'فونت متغیر — همه‌ی وزن‌ها (۱۰۰ تا ۹۰۰)',
        '100' => '۱۰۰ — نازک (Thin)',
        '200' => '۲۰۰ — خیلی سبک (ExtraLight)',
        '300' => '۳۰۰ — سبک (Light)',
        '400' => '۴۰۰ — معمولی (Regular)',
        '500' => '۵۰۰ — متوسط (Medium)',
        '600' => '۶۰۰ — نیمه‌ضخیم (SemiBold)',
        '700' => '۷۰۰ — ضخیم (Bold)',
        '800' => '۸۰۰ — خیلی ضخیم (ExtraBold)',
        '900' => '۹۰۰ — فوق‌ضخیم (Black)',
    ];

    public const SHORT_WEIGHT_LABELS = [
        '100 900' => 'متغیر (۱۰۰–۹۰۰)',
        '100' => '۱۰۰ Thin',
        '200' => '۲۰۰ ExtraLight',
        '300' => '۳۰۰ Light',
        '400' => '۴۰۰ Regular',
        '500' => '۵۰۰ Medium',
        '600' => '۶۰۰ SemiBold',
        '700' => '۷۰۰ Bold',
        '800' => '۸۰۰ ExtraBold',
        '900' => '۹۰۰ Black',
    ];

    public static function familyKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public function cssFamily(): string
    {
        return 'hf-' . substr(md5(self::familyKey($this->name)), 0, 10);
    }

    public function shortWeightLabel(): string
    {
        return self::SHORT_WEIGHT_LABELS[$this->weight] ?? $this->weight;
    }

    public function url(): string
    {
        $path = parse_url(asset($this->file_path), PHP_URL_PATH) ?: '/' . ltrim($this->file_path, '/');

        return $path . '?v=' . $this->updated_at?->timestamp;
    }

    public function cssFormat(): string
    {
        return match (strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION))) {
            'woff2' => 'woff2',
            'woff' => 'woff',
            'otf' => 'opentype',
            default => 'truetype',
        };
    }

    public function deleteFile(): void
    {
        $full = public_path($this->file_path);

        if (is_file($full)) {
            File::delete($full);
        }
    }
}
