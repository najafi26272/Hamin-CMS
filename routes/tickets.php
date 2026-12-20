<?php

use App\Http\Controllers\TicketAttachmentController;
use Illuminate\Support\Facades\Route;

Route::get('/tickets/attachments/{attachment}', [TicketAttachmentController::class, 'download'])
    ->name('tickets.attachments.download');

// پنل پشتیبانی کاربران
Route::prefix('my-tickets')->name('my-tickets.')->group(function () {
    Route::livewire('/', 'admin::my-tickets.index')->name('index');
    Route::livewire('/create', 'admin::my-tickets.create')->name('create');
    Route::livewire('/{ticket}', 'admin::my-tickets.show')->name('show');
});

// پنل مدیریت درخواست‌های پشتیبانی (مدیران پشتیبانی و مسئولان بخش‌ها)
Route::middleware('can:access-support-panel')->group(function () {
    Route::livewire('/tickets', 'admin::tickets.index')->name('tickets.index');
    Route::livewire('/tickets/{ticket}', 'admin::tickets.show')->name('tickets.show');
});

// مدیریت بخش‌های پشتیبانی
Route::middleware('can:manage-ticket-departments')->group(function () {
    Route::livewire('/ticket-departments', 'admin::ticket-departments.index')->name('ticket-departments.index');
    Route::livewire('/ticket-departments/create', 'admin::ticket-departments.form')->name('ticket-departments.create');
    Route::livewire('/ticket-departments/{department}/edit', 'admin::ticket-departments.form')->name('ticket-departments.edit');
});
