<?php


use Illuminate\Support\Facades\Route;

Route::livewire('/permissions', 'admin::permissions.index')->middleware('can:manage-roles')->name('permissions.index');
