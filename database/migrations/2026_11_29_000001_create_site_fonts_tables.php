<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // لیست فونت‌های بارگذاری‌شده (هر فونت فقط یک‌بار ذخیره می‌شود)
        Schema::create('site_fonts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);                 // نام نمایشی در پنل
            $table->string('file_path');                // مسیر نسبت به public (uploads/fonts/xxx.woff2)
            $table->string('weight', 20)->default('100 900'); // وزن‌های پوشش‌داده‌شده توسط فایل
            $table->timestamps();
        });

        // انتساب فونت به هر بخش سایت؛ site_font_id خالی = فونت پیش‌فرض سایت
        Schema::create('site_font_settings', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 40)->unique();       // body | heading | post_title | menu | mobile_menu
            $table->foreignId('site_font_id')->nullable()
                ->constrained('site_fonts')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_font_settings');
        Schema::dropIfExists('site_fonts');
    }
};
