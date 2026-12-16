<?php

use App\Modules\Presence\Http\Controllers\HelpController;
use App\Modules\Presence\Http\Controllers\StudioController;
use App\Modules\Presence\Http\Middleware\EnsureStudioAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', EnsureStudioAccess::class])
    ->prefix('studio')
    ->name('studio.')
    ->group(function () {
        Route::get('/', [StudioController::class, 'index'])->name('index');
        Route::put('/status', [StudioController::class, 'status'])->name('status');
        Route::put('/catatan', [StudioController::class, 'note'])->name('note');
        Route::post('/bantuan', [HelpController::class, 'store'])->middleware('throttle:20,10')->name('help.store');
        Route::post('/bantuan/{help}/ambil', [HelpController::class, 'take'])->whereNumber('help')->name('help.take');
        Route::post('/bantuan/{help}/selesai', [HelpController::class, 'resolve'])->whereNumber('help')->name('help.resolve');
    });
