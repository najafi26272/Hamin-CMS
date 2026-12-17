<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();

            // زیرمنو: اگر parent_id خالی باشد آیتم اصلی است. با حذف والد، زیرمنوها هم حذف می‌شوند.
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();

            // محل نمایش منو (main = هدر، footer = فوتر و ...)
            $table->string('location', 30)->default('main');

            $table->string('title');
            $table->string('type', 10)->default('url');   // url | route | none
            $table->string('url', 2048)->nullable();       // وقتی type = url
            $table->string('route_name')->nullable();      // وقتی type = route
            $table->string('icon', 50)->nullable();        // نام آیکن (Feather)
            $table->string('target', 10)->default('_self'); // _self | _blank
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('icon_color', 7)->nullable();
            $table->timestamps();

            $table->index(['location', 'parent_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
