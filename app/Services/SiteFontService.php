<?php

namespace App\Services;

use App\Models\SiteFont;
use App\Models\SiteFontSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SiteFontService
{
    private const CACHE_KEY = 'site_fonts_css_v2';

    public const SLOTS = [
        'body' => ['بدنه‌ی سایت (Body)', '--font-body', '--font-weight-body', 'general'],
        'post_title' => ['عنوان نوشته‌ها و آثار', '--font-post-title', '--font-weight-post-title', 'general'],
        'menu' => ['منوی دسکتاپ', '--font-menu', '--font-weight-menu', 'general'],
        'mobile_menu' => ['منوی موبایل (واکنشگرا)', '--font-menu-mobile', '--font-weight-menu-mobile', 'general'],
        'admin' => ['پنل مدیریت', '--font-admin', '--font-weight-admin', 'general'],
        'h1' => ['سرتیتر ۱ (H1)', '--font-h1', '--font-weight-h1', 'headings'],
        'h2' => ['سرتیتر ۲ (H2)', '--font-h2', '--font-weight-h2', 'headings'],
        'h3' => ['سرتیتر ۳ (H3)', '--font-h3', '--font-weight-h3', 'headings'],
        'h4' => ['سرتیتر ۴ (H4)', '--font-h4', '--font-weight-h4', 'headings'],
        'h5' => ['سرتیتر ۵ (H5)', '--font-h5', '--font-weight-h5', 'headings'],
        'h6' => ['سرتیتر ۶ (H6)', '--font-h6', '--font-weight-h6', 'headings'],
    ];

    public static function slotsByGroup(string $group): array
    {
        return array_filter(self::SLOTS, fn (array $def) => $def[3] === $group);
    }

    public function css(): string
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => $this->build());
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('site_fonts_css_v1');
    }

    private function build(): string
    {
        if (!Schema::hasTable('site_fonts') || !Schema::hasTable('site_font_settings')) {
            return '';
        }

        $settings = SiteFontSetting::with('font')->get();
        if ($settings->isEmpty()) {
            return '';
        }

        $allFontsByFamily = SiteFont::all()->groupBy(fn (SiteFont $f) => SiteFont::familyKey($f->name));

        $faces = [];
        $vars = [];

        foreach ($settings as $setting) {
            if (!isset(self::SLOTS[$setting->slot])) {
                continue;
            }

            $slotDef = self::SLOTS[$setting->slot];
            $font = $setting->font;

            if ($font) {
                $familyKey = SiteFont::familyKey($font->name);
                $familyFonts = $allFontsByFamily->get($familyKey, collect([$font]));
                $hasAnyFile = false;

                foreach ($familyFonts as $familyFont) {
                    if (!is_file(public_path($familyFont->file_path))) {
                        continue;
                    }

                    $hasAnyFile = true;
                    $faces[$familyFont->id] ??= sprintf(
                        "@font-face{font-family:\"%s\";src:url(\"%s\") format(\"%s\");font-weight:%s;font-style:normal;font-display:swap;}",
                        $familyFont->cssFamily(),
                        $familyFont->url(),
                        $familyFont->cssFormat(),
                        $familyFont->weight
                    );
                }

                if ($hasAnyFile) {
                    $tail = $setting->slot === 'admin'
                        ? '"iransans","Roboto",Helvetica,sans-serif'
                        : '"HaminDigits","%s","Vazirmatn",Tahoma,sans-serif';

                    $stack = $setting->slot === 'admin'
                        ? '"' . $font->cssFamily() . '",' . $tail
                        : sprintf($tail, $font->cssFamily());

                    $vars[] = $slotDef[1] . ':' . $stack . ';';
                }
            }

            $weight = (string) ($setting->font_weight ?? '');
            if ($weight !== '' && isset(SiteFont::ASSIGNABLE_WEIGHTS[$weight])) {
                $vars[] = $slotDef[2] . ':' . $weight . ';';
            }
        }

        if (!$vars) {
            return '';
        }

        $prefix = $faces ? implode("\n", $faces) . "\n" : '';

        return $prefix . ':root{' . implode('', $vars) . '}';
    }
}
