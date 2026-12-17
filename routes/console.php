<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\PostDownloadController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;


Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');



Artisan::command('posts:protect-files', function () {
    $public = Storage::disk('public');
    $private = Storage::disk('local');

    foreach (\App\Models\Post::whereNotNull('main_file')->lazyById() as $post) {
        $path = $post->main_file;

        if (!$public->exists($path)) {
            $this->warn("#{$post->id}: not found on public disk: {$path}");
            continue;
        }

        if (!$private->writeStream($path, $public->readStream($path))
            || $private->size($path) !== $public->size($path)) {
            $this->error("#{$post->id}: copy failed");
            continue;
        }

        $others = collect($post->getAttributes())->except('main_file');

        if ($others->containsStrict($path)) {
            $this->warn("#{$post->id}: also used elsewhere, public copy kept: {$path}");
            continue;
        }

        $public->delete($path);
        $this->info("#{$post->id}: moved");
    }
});
