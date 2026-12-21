<?php

use App\Http\Controllers\Settings\GoogleCalendarController;
use App\Http\Controllers\Settings\NegocioController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/negocio', [NegocioController::class, 'edit'])->name('negocio.edit');
    Route::patch('settings/negocio', [NegocioController::class, 'update'])->name('negocio.update');
    Route::post('settings/negocio/pagina-publica', [NegocioController::class, 'personalizar'])->name('negocio.personalizar');

    // Google Calendar do usuário: conectar, retorno do Google e desconectar
    Route::get('settings/google-calendar', [GoogleCalendarController::class, 'edit'])->name('google-calendar.edit');
    Route::post('settings/google-calendar', [GoogleCalendarController::class, 'conectar'])->name('google-calendar.conectar');
    Route::get('settings/google-calendar/retorno', [GoogleCalendarController::class, 'retorno'])->name('google-calendar.retorno');
    Route::delete('settings/google-calendar', [GoogleCalendarController::class, 'desconectar'])->name('google-calendar.desconectar');

    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
