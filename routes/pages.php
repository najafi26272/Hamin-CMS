<?php

use App\Http\Controllers\SiteController;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

Route::middleware('can:manage-pages')->group(function () {
    Route::livewire('/pages', 'admin::pages.index')->name('pages.index');
    Route::livewire('/pages/create', 'admin::pages.form')->name('pages.create');
    Route::livewire('/pages/{page}/edit', 'admin::pages.form')->name('pages.edit');
    Route::get('/pages/{page}/builder', fn (Page $page) => redirect()->route('pages.edit', ['page' => $page]))->name('pages.builder');
    Route::get('/pages/{page}/preview', [SiteController::class, 'previewPage'])->name('pages.preview');
});
