<?php

use App\Http\Controllers\Settings\AuditController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\UsersController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('configuracion/usuarios', [UsersController::class, 'index'])
        ->middleware('can:manageUsers')
        ->name('settings.users.index');
    Route::post('configuracion/usuarios', [UsersController::class, 'store'])
        ->middleware('can:manageUsers')
        ->name('settings.users.store');
    Route::put('configuracion/usuarios/{user}', [UsersController::class, 'update'])
        ->middleware('can:manageUsers')
        ->name('settings.users.update');
    Route::delete('configuracion/usuarios/{user}', [UsersController::class, 'destroy'])
        ->middleware('can:manageUsers')
        ->name('settings.users.destroy');

    Route::get('configuracion/auditoria', [AuditController::class, 'index'])
        ->middleware('can:viewAudit')
        ->name('settings.audit.index');
});
