<?php

use App\Modules\Documents\Http\Controllers\AssetsController;
use App\Modules\Documents\Http\Controllers\DocumentSettingsController;
use App\Modules\Documents\Http\Controllers\InternsController;
use App\Modules\Documents\Http\Controllers\IssuedDocumentsController;
use App\Modules\Documents\Http\Controllers\MyDocumentsController;
use App\Modules\Documents\Http\Controllers\TemplatesController;
use App\Modules\Documents\Http\Controllers\VerifyController;
use App\Modules\Identity\Access\Permission;
use Illuminate\Support\Facades\Route;

// Dokumen (docs/20). Issuing is for Superadmin and Project Director; templates and settings for Superadmin.
Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::middleware('permission:'.Permission::IssueDocuments->value)->prefix('dokumen')->name('documents.')->group(function () {
        Route::get('/', [IssuedDocumentsController::class, 'index'])->name('index');
        Route::get('/terbitkan', [IssuedDocumentsController::class, 'create'])->name('create');
        Route::get('/periksa', [IssuedDocumentsController::class, 'check'])->middleware('throttle:60,1')->name('check');
        Route::post('/', [IssuedDocumentsController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::post('/{document}/cabut', [IssuedDocumentsController::class, 'revoke'])->whereNumber('document')->name('revoke');

        Route::get('/pemagang', [InternsController::class, 'index'])->name('interns');
        Route::put('/pemagang/{user}', [InternsController::class, 'update'])->whereNumber('user')->name('interns.update');
        Route::put('/pemagang/{user}/nilai', [InternsController::class, 'scores'])->whereNumber('user')->name('interns.scores');
    });

    // Issuers any document, the recipient their own when Pengaturan dokumen allows it (checked in the controller)
    Route::get('/dokumen/{document}/pdf', [IssuedDocumentsController::class, 'download'])->whereNumber('document')->middleware('throttle:60,1')->name('documents.download');
    Route::get('/dokumen-saya', MyDocumentsController::class)->name('documents.mine');
    // Issuers and template editors see the images (checked in the controller)
    Route::get('/dokumen/aset/{asset}', [AssetsController::class, 'show'])->whereNumber('asset')->name('documents.assets.show');

    Route::middleware('permission:'.Permission::ManageDocumentTemplates->value)->prefix('admin/dokumen/template')->name('documents.templates.')->group(function () {
        Route::get('/', [TemplatesController::class, 'index'])->name('index');
        Route::post('/', [TemplatesController::class, 'store'])->name('store');
        Route::get('/{template}', [TemplatesController::class, 'edit'])->whereNumber('template')->name('edit');
        Route::put('/{template}', [TemplatesController::class, 'update'])->whereNumber('template')->name('update');
        Route::post('/{template}/salin', [TemplatesController::class, 'duplicate'])->whereNumber('template')->name('duplicate');
        Route::post('/{template}/aktif', [TemplatesController::class, 'toggle'])->whereNumber('template')->name('toggle');
        Route::get('/{template}/pratinjau', [TemplatesController::class, 'preview'])->whereNumber('template')->middleware('throttle:30,1')->name('preview');
        Route::get('/{template}/contoh', [TemplatesController::class, 'sample'])->whereNumber('template')->middleware('throttle:60,1')->name('sample');
    });

    Route::middleware('permission:'.Permission::ManageDocumentTemplates->value)->prefix('admin/dokumen/aset')->name('documents.assets.')->group(function () {
        Route::post('/', [AssetsController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::delete('/{asset}', [AssetsController::class, 'destroy'])->whereNumber('asset')->name('destroy');
    });

    Route::middleware('permission:'.Permission::ManageSettings->value)->prefix('admin/dokumen/pengaturan')->name('admin.documents.settings.')->group(function () {
        Route::get('/', [DocumentSettingsController::class, 'edit'])->name('edit');
        Route::put('/', [DocumentSettingsController::class, 'update'])->name('update');
        Route::post('/kop', [DocumentSettingsController::class, 'letterhead'])->middleware('throttle:20,1')->name('letterhead');
    });
});

// The page behind the QR code: public, so a campus can check a document without an account
Route::get('/v/{code}', VerifyController::class)->where('code', '[A-Za-z0-9]{6,24}')->middleware('throttle:30,1')->name('documents.verify');
