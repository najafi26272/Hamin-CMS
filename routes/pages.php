<?php

use Illuminate\Support\Facades\Route;

Route::middleware('can:manage-pages')->group(function () {
    Route::livewire('/pages', 'admin::pages.index')->name('pages.index');
    Route::livewire('/pages/create', 'admin::pages.form')->name('pages.create');
    Route::livewire('/pages/{page}/edit', 'admin::pages.form')->name('pages.edit');
});
