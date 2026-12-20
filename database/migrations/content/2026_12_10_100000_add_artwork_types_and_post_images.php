<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_types', function (Blueprint $table) {
            if (! Schema::hasColumn('post_types', 'key')) {
                $table->string('key', 20)->unique()->after('id');
            }
            if (! Schema::hasColumn('post_types', 'slug')) {
                $table->string('slug', 190)->unique()->after('name');
            }
            if (! Schema::hasColumn('post_types', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0)->after('slug');
            }
        });

        $defaults = [
            ['key' => 'visual', 'name' => 'نگاره‌ها', 'slug' => 'نگاره‌ها', 'sort_order' => 1],
            ['key' => 'audio', 'name' => 'نواها', 'slug' => 'نواها', 'sort_order' => 2],
            ['key' => 'video', 'name' => 'نماها', 'slug' => 'نماها', 'sort_order' => 3],
            ['key' => 'poem', 'name' => 'سروده‌ها', 'slug' => 'سروده‌ها', 'sort_order' => 4],
        ];

        foreach ($defaults as $row) {
            if (! DB::table('post_types')->where('key', $row['key'])->exists()) {
                DB::table('post_types')->insert($row + [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::create('post_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_images');
    }
};
