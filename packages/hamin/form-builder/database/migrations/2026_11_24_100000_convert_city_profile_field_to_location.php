<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * فیلد پروفایل «شهر» (متنی) حذف شده و فیلد «استان و شهر» (location) جایگزین آن شده است.
 * فیلدهای قدیمی در فرم‌های موجود به نوع جدید تبدیل می‌شوند. نام فیلد (name) عوض نمی‌شود
 * تا ستون پاسخ‌های قبلی در خروجی CSV همان ستون بماند؛ پاسخ‌های قدیمی همان متن شهر را نگه می‌دارند.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('form_builder_fields')->where('kind', 'profile')->where('type', 'city')
            ->update(['type' => 'location']);

        DB::table('form_builder_fields')->where('kind', 'profile')->where('type', 'location')->where('label', 'شهر')
            ->update(['label' => 'استان و شهر']);
    }

    public function down(): void
    {
        DB::table('form_builder_fields')->where('kind', 'profile')->where('type', 'location')
            ->update(['type' => 'city']);
    }
};
