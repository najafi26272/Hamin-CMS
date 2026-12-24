<?php

use App\Http\Controllers\PostDownloadController;
use App\Http\Controllers\PostReactionController;
use App\Http\Controllers\SiteController;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

// سایت عمومی
Route::controller(SiteController::class)->name('site.')->group(function () {
    $reserved = '(?!(?:panel|login|register|logout|posts|post|articles|category|artists|invitations|content|page|page-builder|forms|api|livewire|storage|assets|uploads|up)(?:/|$))[^/]+';

    Route::get('/', 'home')->name('home');
    Route::get('/content', 'posts')->name('content.index');
    Route::get('/content/{slug}', 'contentByType')->name('content');
    Route::get('/posts', 'posts')->name('posts');
    Route::get('/articles', 'articles')->name('articles');
    Route::get('/category/{category:slug}', fn (Category $category) => redirect()->to($category->url, 301))
        ->name('category.legacy');
    Route::get('/post/{post:slug}', 'legacyPost')->name('post.legacy');
    Route::post('/post/{post:slug}/comments', 'storeComment')->middleware('throttle:5,1')->name('comments.store');
    Route::get('/artists', 'artists')->name('artists');
    Route::get('/artists/{username}', 'artist')->name('artist');
    Route::get('/invitations', 'events')->name('invitations');
    Route::get('/invitations/{event:slug}', 'event')->name('invitation');

    Route::get('/posts/{post}/download', PostDownloadController::class)
        ->middleware('throttle:30,1')
        ->name('post.download');

    Route::post('/post/{post}/like', [PostReactionController::class, 'toggleLike'])
        ->middleware('throttle:60,1')
        ->name('post.like');
    Route::post('/post/{post}/bookmark', [PostReactionController::class, 'toggleBookmark'])
        ->middleware('throttle:60,1')
        ->name('post.bookmark');

    Route::get('/page-builder/elements/{element}/items', 'pageBuilderElementItems')
        ->middleware('throttle:60,1')
        ->name('page-builder.element.items');

    Route::get('/page/{slug}', fn (string $slug) => redirect()->route('site.page', ['page' => $slug], 301));
    Route::get('/{section}/{post:slug}', 'post')
        ->where('section', $reserved)
        ->name('post');
    Route::get('/{page}', 'page')
        ->where('page', $reserved)
        ->name('page');
});
