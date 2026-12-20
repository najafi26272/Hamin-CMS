<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            if (! Schema::hasColumn('posts', 'main_file')) {
                $table->string('main_file')->nullable();
            }
            if (! Schema::hasColumn('posts', 'main_file_name')) {
                $table->string('main_file_name', 190)->nullable();
            }
            $table->unsignedBigInteger('downloads_count')->default(0);
        });

        Schema::create('post_downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->default('file'); // file | link
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('downloaded_at')->useCurrent();

            $table->index(['post_id', 'downloaded_at']);
        });

        // فایل‌های اصلی قبلا روی دیسک public بودند و با آدرس مستقیم باز می‌شدند
        $this->moveMainFiles('public', 'local');
    }

    public function down(): void
    {
        $this->moveMainFiles('local', 'public');

        Schema::dropIfExists('post_downloads');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('downloads_count');
        });
    }

    private function moveMainFiles(string $from, string $to): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);

        DB::table('posts')->whereNotNull('main_file')->orderBy('id')
            ->each(function ($post) use ($source, $target) {
                $path = $post->main_file;

                if (! $source->exists($path) || $target->exists($path)) {
                    return;
                }

                $stream = $source->readStream($path);
                $target->writeStream($path, $stream);

                if (is_resource($stream)) {
                    fclose($stream);
                }

                $source->delete($path);
            });
    }
};
