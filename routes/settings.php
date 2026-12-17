<?php

use Illuminate\Support\Facades\Route;

/*
 * Ajustes de cada persona. No hay perfil: el nombre y la foto vienen de Google
 * y se refrescan en cada ingreso.
 */
Route::middleware(['auth', 'verified', 'aprobado'])->group(function () {
    Route::redirect('settings', '/settings/appearance');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
