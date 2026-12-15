<?php

use App\Modules\Inbox\Http\Controllers\InboxController;
use Illuminate\Support\Facades\Route;

// The bell panel (docs/19): every signed-in person has one; what is in it follows their permissions
Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('/untuk-kamu', [InboxController::class, 'show'])->name('inbox.show');
    Route::get('/untuk-kamu/jumlah', [InboxController::class, 'count'])->name('inbox.count');
    Route::post('/notifikasi/dibaca', [InboxController::class, 'readAll'])->name('inbox.read-all');
    Route::post('/notifikasi/{notification}/buka', [InboxController::class, 'open'])->whereUuid('notification')->name('inbox.open');
});
