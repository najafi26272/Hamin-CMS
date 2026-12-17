<?php

use Illuminate\Support\Facades\Route;

// تنظیمات سایت: عنوان، توضیحات، لوگو، فاوآیکن و حالت توسعه
Route::livewire('/settings', 'admin::settings.index')->middleware('can:manage-settings')->name('settings.index');
Route::livewire('/fonts', 'admin::settings.fonts')->middleware('can:manage-fonts')->name('fonts.index');
