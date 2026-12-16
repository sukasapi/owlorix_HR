<?php

use App\Modules\Identity\Access\Permission;
use App\Modules\Schedules\Http\Controllers\AgendaController;
use App\Modules\Schedules\Http\Controllers\MeetingRoomController;
use App\Modules\Schedules\Http\Controllers\ScheduleController;
use App\Modules\Schedules\Http\Controllers\ScheduleTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed'])->group(function () {
    // Reading: everyone who sees projects reads the board and every jadwal (docs/21)
    Route::middleware('permission:'.Permission::ViewProjects->value.'|'.Permission::ManageProjects->value)->group(function () {
        Route::get('/agenda', [AgendaController::class, 'week'])->name('agenda.week');
        Route::get('/jadwal/proyek/{project}', [ScheduleController::class, 'forProject'])->name('schedules.project');
    });

    // Writing: Project Manager, Project Director, Superadmin
    Route::middleware('permission:'.Permission::ManageSchedules->value)
        ->prefix('jadwal')
        ->name('schedules.')
        ->group(function () {
            Route::get('/pilihan', [ScheduleController::class, 'options'])->name('options');
            Route::post('/', [ScheduleController::class, 'store'])->name('store');
            Route::put('/{schedule}', [ScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
            Route::delete('/{schedule}', [ScheduleController::class, 'destroy'])->whereNumber('schedule')->name('destroy');
        });

    // Jenis jadwal in Pengaturan: Superadmin
    Route::middleware('permission:'.Permission::ManageSettings->value)
        ->prefix('admin/jenis-jadwal')
        ->name('admin.schedule-types.')
        ->group(function () {
            Route::get('/', [ScheduleTypeController::class, 'index'])->name('index');
            Route::post('/', [ScheduleTypeController::class, 'store'])->name('store');
            Route::put('/{type}', [ScheduleTypeController::class, 'update'])->name('update');
            Route::delete('/{type}', [ScheduleTypeController::class, 'destroy'])->name('destroy');
        });

    // Ruang rapat in Pengaturan: Superadmin
    Route::middleware('permission:'.Permission::ManageSettings->value)
        ->prefix('admin/ruang-rapat')
        ->name('admin.meeting-rooms.')
        ->group(function () {
            Route::get('/', [MeetingRoomController::class, 'index'])->name('index');
            Route::post('/', [MeetingRoomController::class, 'store'])->name('store');
            Route::put('/alamat', [MeetingRoomController::class, 'domains'])->name('domains');
            Route::put('/{room}', [MeetingRoomController::class, 'update'])->whereNumber('room')->name('update');
            Route::delete('/{room}', [MeetingRoomController::class, 'destroy'])->whereNumber('room')->name('destroy');
        });
});
