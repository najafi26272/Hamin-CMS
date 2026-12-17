<?php


use Illuminate\Support\Facades\Route;


Route::livewire('/menus', 'admin::menus.menus')->middleware('can:manage-menus')->name('menus.index');
