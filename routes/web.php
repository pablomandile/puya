<?php

use App\Http\Controllers\Admin\NubeController;
use App\Http\Controllers\Admin\SubirController;
use App\Http\Controllers\Admin\UsuariosController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\PistaController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\ScriptController;
use Illuminate\Support\Facades\Route;

/*
 * Entrada: sólo con Google. Las rutas de /auth van en inglés porque el redirect
 * queda registrado en Google Cloud y cambiarlo después es un trámite.
 */
// Lo que muestra el service worker sin conexión. Pública: sin red no hay sesión que valga.
Route::view('sin-conexion', 'sin-conexion')->name('sin-conexion');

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

// Escuchar: cualquier usuario aprobado.
Route::middleware(['auth', 'aprobado'])->group(function () {
    Route::get('/', [BibliotecaController::class, 'index'])->name('inicio');
    Route::get('interpretes', [BibliotecaController::class, 'interpretes'])->name('interpretes');
    Route::get('canciones', [BibliotecaController::class, 'canciones'])->name('canciones');
    Route::get('buscar', [BibliotecaController::class, 'buscar'])->name('buscar');

    Route::get('albums/{album}', [AlbumController::class, 'show'])->name('albums.show');
    Route::get('albums/{album}/portada', [AlbumController::class, 'portada'])->name('albums.portada');

    Route::get('pistas/{pista}/audio', [AudioController::class, 'audio'])->name('pistas.audio');

    // Darle play a algo que está sólo en la nube lo trae al servidor.
    Route::post('pistas/{pista}/traer', [PistaController::class, 'traer'])->name('pistas.traer');
    Route::get('pistas/{pista}/estado', [PistaController::class, 'estado'])->name('pistas.estado');

    // Playlists: todas públicas. Cualquiera arma las suyas; el controlador
    // deja editar sólo al dueño o a un admin. El checkbox es de cada oyente.
    Route::post('playlists', [PlaylistController::class, 'store'])->name('playlists.store');
    Route::get('playlists/{playlist}', [PlaylistController::class, 'show'])->name('playlists.show');
    Route::patch('playlists/{playlist}', [PlaylistController::class, 'update'])->name('playlists.update');
    Route::delete('playlists/{playlist}', [PlaylistController::class, 'destroy'])->name('playlists.destroy');
    Route::post('playlists/{playlist}/pistas', [PlaylistController::class, 'agregar'])->name('playlists.agregar');
    Route::post('playlists/{playlist}/revisar', [PlaylistController::class, 'revisar'])->name('playlists.revisar');
    Route::put('playlists/{playlist}/orden', [PlaylistController::class, 'ordenar'])->name('playlists.ordenar');
    Route::put('playlists/{playlist}/marcas', [PlaylistController::class, 'marcarTodos'])->name('playlists.marcarTodos');
    Route::post('playlists/{playlist}/pausas', [PlaylistController::class, 'agregarPausa'])->name('playlists.agregarPausa');

    Route::scopeBindings()->group(function () {
        Route::delete('playlists/{playlist}/items/{item}', [PlaylistController::class, 'quitar'])->name('playlists.quitar');
        Route::put('playlists/{playlist}/items/{item}/marca', [PlaylistController::class, 'marcar'])->name('playlists.marcar');
        Route::patch('playlists/{playlist}/pausas/{item}', [PlaylistController::class, 'cambiarPausa'])->name('playlists.cambiarPausa');
    });

    // Scripts: los ve y los descarga cualquiera; los arman los editores y los admins.
    Route::get('scripts/{script}', [ScriptController::class, 'show'])->name('scripts.show');
    Route::get('scripts/{script}/pdf', [ScriptController::class, 'pdf'])->name('scripts.pdf');
    Route::get('scripts/{script}/texto', [ScriptController::class, 'texto'])->name('scripts.texto');

    Route::middleware('editor')->group(function () {
        Route::post('scripts', [ScriptController::class, 'store'])->name('scripts.store');
        Route::patch('scripts/{script}', [ScriptController::class, 'update'])->name('scripts.update');
        Route::delete('scripts/{script}', [ScriptController::class, 'destroy'])->name('scripts.destroy');
        Route::post('scripts/{script}/playlists', [ScriptController::class, 'agregarPlaylist'])->name('scripts.agregarPlaylist');

        Route::scopeBindings()->group(function () {
            Route::delete('scripts/{script}/bloques/{bloque}', [ScriptController::class, 'quitarBloque'])->name('scripts.quitarBloque');
            Route::patch('scripts/{script}/lineas/{linea}', [ScriptController::class, 'comentar'])->name('scripts.comentar');
        });
    });
});

// Administrar: subir, corregir y borrar el catálogo, y decidir quién entra.
Route::middleware(['auth', 'aprobado', 'admin'])->group(function () {
    Route::patch('albums/{album}', [AlbumController::class, 'update'])->name('albums.update');
    Route::delete('albums/{album}', [AlbumController::class, 'destroy'])->name('albums.destroy');
    Route::post('albums/{album}/portada', [AlbumController::class, 'subirPortada'])->name('albums.portada.update');
    Route::post('albums/{album}/liberar', [AlbumController::class, 'liberar'])->name('albums.liberar');

    // Descargas: sólo admins. Lo que está sólo en la nube se trae a una copia
    // temporal que se borra apenas se descargó.
    Route::get('pistas/{pista}/descargar', [AudioController::class, 'descargar'])->name('pistas.descargar');
    Route::get('albums/{album}/descargar', [AudioController::class, 'descargarAlbum'])->name('albums.descargar');
    Route::post('pistas/{pista}/temporal', [AudioController::class, 'prepararTemporal'])->name('pistas.temporal');
    Route::delete('pistas/{pista}/temporal', [AudioController::class, 'borrarTemporal'])->name('pistas.temporal.destroy');

    Route::patch('pistas/{pista}', [PistaController::class, 'update'])->name('pistas.update');
    Route::delete('pistas/{pista}', [PistaController::class, 'destroy'])->name('pistas.destroy');

    // Lo guardado en este dispositivo para escuchar sin conexión. La página no
    // trae datos del servidor: los lee de la caché del navegador.
    Route::inertia('dispositivo', 'Dispositivo')->name('dispositivo');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('subir', [SubirController::class, 'index'])->name('subir');
        Route::post('subir', [SubirController::class, 'store'])->name('subir.store');

        Route::get('nube', [NubeController::class, 'index'])->name('nube');
        Route::post('nube', [NubeController::class, 'store'])->name('nube.store');
        Route::patch('nube/{fuente}', [NubeController::class, 'update'])->name('nube.update');
        Route::delete('nube/{fuente}', [NubeController::class, 'destroy'])->name('nube.destroy');
        Route::post('nube/{fuente}/probar', [NubeController::class, 'probar'])->name('nube.probar');
        Route::get('nube/{fuente}/explorar', [NubeController::class, 'explorar'])->name('nube.explorar');
        Route::post('nube/{fuente}/importar', [NubeController::class, 'importar'])->name('nube.importar');
        Route::post('albums/{album}/leer', [NubeController::class, 'leer'])->name('nube.leer');

        Route::get('usuarios', [UsuariosController::class, 'index'])->name('usuarios');
        Route::patch('usuarios/{usuario}/estado', [UsuariosController::class, 'estado'])->name('usuarios.estado');
        Route::patch('usuarios/{usuario}/rol', [UsuariosController::class, 'rol'])->name('usuarios.rol');
    });
});

require __DIR__.'/settings.php';
