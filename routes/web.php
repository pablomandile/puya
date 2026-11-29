<?php

use App\Http\Controllers\Admin\UsuariosController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SesionController;
use Illuminate\Support\Facades\Route;

/*
 * Entrada: sólo con Google. Las rutas de /auth van en inglés porque el redirect
 * queda registrado en Google Cloud y cambiarlo después es un trámite.
 */
Route::middleware('guest')->group(function () {
    Route::get('login', [SesionController::class, 'login'])->name('login');

    Route::get('auth/google/redirect', [GoogleController::class, 'redirigir'])
        ->name('google.redirect');

    Route::get('auth/google/callback', [GoogleController::class, 'volver'])
        ->name('google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [SesionController::class, 'logout'])->name('logout');

    Route::get('espera', [SesionController::class, 'espera'])->name('espera');
});

Route::middleware(['auth', 'aprobado'])->group(function () {
    Route::inertia('/', 'Biblioteca')->name('inicio');
});

Route::middleware(['auth', 'aprobado', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('usuarios', [UsuariosController::class, 'index'])->name('usuarios');
    Route::patch('usuarios/{usuario}/estado', [UsuariosController::class, 'estado'])->name('usuarios.estado');
    Route::patch('usuarios/{usuario}/rol', [UsuariosController::class, 'rol'])->name('usuarios.rol');
});

require __DIR__.'/settings.php';
