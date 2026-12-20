<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('site_font_settings', 'font_weight')) {
            Schema::table('site_font_settings', function (Blueprint $table) {
                $table->string('font_weight', 10)->nullable()->after('site_font_id');
            });
        }

        $legacyHeading = DB::table('site_font_settings')->where('slot', 'heading')->first();

        if ($legacyHeading && $legacyHeading->site_font_id) {
            $now = now();
            foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $tag) {
                $exists = DB::table('site_font_settings')->where('slot', $tag)->exists();
                if (!$exists) {
                    DB::table('site_font_settings')->insert([
                        'slot' => $tag,
                        'site_font_id' => $legacyHeading->site_font_id,
                        'font_weight' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('site_font_settings', 'font_weight')) {
            Schema::table('site_font_settings', function (Blueprint $table) {
                $table->dropColumn('font_weight');
            });
        }
    }
};
