<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_departments', function (Blueprint $table) {
            $table->dropUnique('ticket_departments_slug_unique');
            $table->dropColumn(['slug', 'sort_order']);
        });

        Schema::table('ticket_departments', function (Blueprint $table) {
            $table->foreignId('responder_id')
                ->nullable()
                ->after('name')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responder_id');
        });

        Schema::table('ticket_departments', function (Blueprint $table) {
            $table->string('slug', 190)->nullable()->unique()->after('name');
            $table->unsignedInteger('sort_order')->default(0)->after('is_active');
        });
    }
};
