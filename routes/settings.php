<?php

use Illuminate\Support\Facades\Route;

// تنظیمات عمومی سایت و تنظیمات پوسته
Route::livewire('/settings', 'admin::settings.index')->middleware('can:manage-settings')->name('settings.index');
Route::livewire('/theme', 'admin::settings.theme')->middleware('can:manage-settings')->name('theme.index');
Route::livewire('/fonts', 'admin::settings.fonts')->middleware('can:manage-fonts')->name('fonts.index');
