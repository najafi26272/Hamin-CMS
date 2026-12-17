<?php

use Illuminate\Support\Facades\Route;

Route::middleware('can:manage-events')->group(function () {
    Route::livewire('/invitations', 'admin::events.index')->name('events.index');
    Route::livewire('/invitations/create', 'admin::events.form')->name('events.create');
    Route::livewire('/invitations/{event}/edit', 'admin::events.form')->name('events.edit');
});
