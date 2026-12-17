<?php

use App\Modules\Announcements\Http\Controllers\AnnouncementController;
use App\Modules\Presence\Http\Middleware\EnsureStudioAccess;
use Illuminate\Support\Facades\Route;

// The same people as Digital Studio
Route::middleware(['auth', 'password.changed', EnsureStudioAccess::class])
    ->prefix('pengumuman')
    ->name('announcements.')
    ->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->name('index');
        Route::post('/', [AnnouncementController::class, 'store'])->middleware('throttle:20,10')->name('store');
        Route::put('/{announcement}', [AnnouncementController::class, 'update'])->whereNumber('announcement')->name('update');
        Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('destroy');
        Route::post('/{announcement}/dibaca', [AnnouncementController::class, 'read'])->whereNumber('announcement')->name('read');
    });
