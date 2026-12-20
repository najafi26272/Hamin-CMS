<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/blog', 'admin::articles.index')->middleware('can:view-articles')->name('articles.index');
Route::livewire('/blog/create', 'admin::articles.form')->middleware('can:create-article')->name('articles.create');
Route::livewire('/blog/{post}/edit', 'admin::articles.form')->middleware('can:update-article,post')->name('articles.edit');
