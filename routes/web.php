<?php

use App\Backups\Backups;
use App\Http\Controllers\Admin\ActividadController;
use App\Http\Controllers\Admin\BackupsController;
use App\Http\Controllers\Admin\EstadisticasController;
use App\Http\Controllers\Admin\HabilitarController;
use App\Http\Controllers\Admin\LugaresController;
use App\Http\Controllers\Admin\NubeController;
use App\Http\Controllers\Admin\SubirController;
use App\Http\Controllers\Admin\UsuariosController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\CarpetaController;
use App\Http\Controllers\EscuchaController;
use App\Http\Controllers\LogoDeLugarController;
use App\Http\Controllers\LugarActualController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\PistaController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\RespaldoController;
use App\Http\Controllers\ScriptController;
use Illuminate\Support\Facades\Route;

/*
 * Entrada: con email y contraseña (las rutas las pone Fortify, ver
 * config/fortify.php) o con Google. Las de /auth van en inglés porque el
 * redirect queda registrado en Google Cloud y cambiarlo después es un trámite.
 */
// Lo que muestra el service worker sin conexión. Pública: sin red no hay sesión que valga.
Route::view('sin-conexion', 'sin-conexion')->name('sin-conexion');

// El manual de uso: público, para que se pueda leer antes de tener cuenta.
Route::get('manual', ManualController::class)->name('manual');

// El logo de cada lugar: público, porque el registro los muestra.
Route::get('lugares/{lugar}/logo', LogoDeLugarController::class)->name('lugares.logo');

Route::middleware('guest')->group(function () {
    Route::get('auth/google/redirect', [GoogleController::class, 'redirigir'])
        ->name('google.redirect');

    Route::get('auth/google/callback', [GoogleController::class, 'volver'])
        ->name('google.callback');
});

// Con el email confirmado pero sin aprobar: espera, y mientras tanto elige sus lugares.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('espera', [SesionController::class, 'espera'])->name('espera');
    Route::put('espera/lugares', [SesionController::class, 'lugares'])->name('espera.lugares');
});

// Escuchar: cualquier usuario aprobado, lo que esté habilitado en el lugar donde está.
Route::middleware(['auth', 'verified', 'aprobado'])->group(function () {
    // «¿Dónde estás?»: el lugar elegido decide el rol (ver LugarActual).
    Route::get('lugar', [LugarActualController::class, 'elegir'])->name('lugar.elegir');
    Route::put('lugar', [LugarActualController::class, 'establecer'])->name('lugar.establecer');

    Route::get('/', [BibliotecaController::class, 'index'])->name('inicio');
    Route::get('interpretes', [BibliotecaController::class, 'interpretes'])->name('interpretes');
    Route::get('canciones', [BibliotecaController::class, 'canciones'])->name('canciones');
    Route::get('buscar', [BibliotecaController::class, 'buscar'])->name('buscar');

    Route::get('albums/{album}', [AlbumController::class, 'show'])->name('albums.show');
    Route::get('albums/{album}/portada', [AlbumController::class, 'portada'])->name('albums.portada');

    Route::get('pistas/{pista}/audio', [AudioController::class, 'audio'])->name('pistas.audio');
    // Cuánto se escuchó (para las estadísticas): el reproductor avisa mientras suena.
    Route::post('escuchas', [EscuchaController::class, 'store'])->middleware('throttle:escuchas')->name('escuchas.store');

    // Darle play a algo que está sólo en la nube lo trae al servidor.
    Route::post('pistas/{pista}/traer', [PistaController::class, 'traer'])->middleware('throttle:traer')->name('pistas.traer');
    Route::get('pistas/{pista}/estado', [PistaController::class, 'estado'])->name('pistas.estado');

    // Playlists: cualquiera arma las suyas. Las ven su dueño, los admins y los
    // lugares donde un admin la habilitó (ver PlaylistPolicy). El checkbox es de
    // cada oyente.
    Route::post('playlists', [PlaylistController::class, 'store'])->name('playlists.store');
    Route::get('playlists/{playlist}', [PlaylistController::class, 'show'])->name('playlists.show');
    Route::patch('playlists/{playlist}', [PlaylistController::class, 'update'])->name('playlists.update');
    Route::delete('playlists/{playlist}', [PlaylistController::class, 'destroy'])->name('playlists.destroy');
    Route::post('playlists/{playlist}/duplicar', [PlaylistController::class, 'duplicar'])->name('playlists.duplicar');
    Route::post('playlists/{playlist}/pistas', [PlaylistController::class, 'agregar'])->name('playlists.agregar');
    Route::post('playlists/{playlist}/revisar', [PlaylistController::class, 'revisar'])->name('playlists.revisar');
    Route::put('playlists/{playlist}/orden', [PlaylistController::class, 'ordenar'])->name('playlists.ordenar');
    Route::put('playlists/{playlist}/marcas', [PlaylistController::class, 'marcarTodos'])->name('playlists.marcarTodos');
    Route::post('playlists/{playlist}/pausas', [PlaylistController::class, 'agregarPausa'])->name('playlists.agregarPausa');
    // Grupos: se insertan copiados, en un bloque que se mueve entero.
    Route::post('playlists/{playlist}/grupos', [PlaylistController::class, 'insertarGrupo'])->name('playlists.insertarGrupo');
    // Deshacer y rehacer: el historial de cada playlist (ver Playlist::cambiar()).
    Route::post('playlists/{playlist}/deshacer', [PlaylistController::class, 'deshacer'])->name('playlists.deshacer');
    Route::post('playlists/{playlist}/rehacer', [PlaylistController::class, 'rehacer'])->name('playlists.rehacer');

    Route::scopeBindings()->group(function () {
        Route::delete('playlists/{playlist}/items/{item}', [PlaylistController::class, 'quitar'])->name('playlists.quitar');
        Route::put('playlists/{playlist}/items/{item}/marca', [PlaylistController::class, 'marcar'])->name('playlists.marcar');
        Route::patch('playlists/{playlist}/pausas/{item}', [PlaylistController::class, 'cambiarPausa'])->name('playlists.cambiarPausa');
        // Un tema dividido en partes (un tramo del archivo cada una).
        Route::post('playlists/{playlist}/items/{item}/dividir', [PlaylistController::class, 'dividir'])->name('playlists.dividir');
        Route::patch('playlists/{playlist}/items/{item}/tramo', [PlaylistController::class, 'cambiarTramo'])->name('playlists.cambiarTramo');
        Route::post('playlists/{playlist}/items/{item}/unir', [PlaylistController::class, 'unir'])->name('playlists.unir');
        // Los bloques de los grupos insertados.
        Route::post('playlists/{playlist}/bloques/{bloque}/desagrupar', [PlaylistController::class, 'desagrupar'])->name('playlists.desagrupar');
        Route::delete('playlists/{playlist}/bloques/{bloque}', [PlaylistController::class, 'quitarBloque'])->name('playlists.quitarBloque');
    });

    // Scripts: como las playlists, los arma cualquiera y se ven según ScriptPolicy.
    Route::post('carpetas', [CarpetaController::class, 'store'])->name('carpetas.store');
    Route::get('carpetas/{carpeta}', [CarpetaController::class, 'show'])->name('carpetas.show');
    Route::patch('carpetas/{carpeta}', [CarpetaController::class, 'update'])->name('carpetas.update');
    Route::delete('carpetas/{carpeta}', [CarpetaController::class, 'destroy'])->name('carpetas.destroy');
    Route::post('carpetas/{carpeta}/playlists', [CarpetaController::class, 'ponerPlaylist'])->name('carpetas.ponerPlaylist');
    Route::delete('carpetas/{carpeta}/playlists/{playlist}', [CarpetaController::class, 'sacarPlaylist'])->scopeBindings()->name('carpetas.sacarPlaylist');

    Route::get('scripts/{script}', [ScriptController::class, 'show'])->name('scripts.show');
    Route::get('scripts/{script}/pdf', [ScriptController::class, 'pdf'])->name('scripts.pdf');
    Route::get('scripts/{script}/texto', [ScriptController::class, 'texto'])->name('scripts.texto');
    Route::post('scripts', [ScriptController::class, 'store'])->name('scripts.store');
    Route::patch('scripts/{script}', [ScriptController::class, 'update'])->name('scripts.update');
    Route::delete('scripts/{script}', [ScriptController::class, 'destroy'])->name('scripts.destroy');
    Route::post('scripts/{script}/playlists', [ScriptController::class, 'agregarPlaylist'])->name('scripts.agregarPlaylist');

    Route::scopeBindings()->group(function () {
        Route::delete('scripts/{script}/bloques/{bloque}', [ScriptController::class, 'quitarBloque'])->name('scripts.quitarBloque');
        Route::patch('scripts/{script}/lineas/{linea}', [ScriptController::class, 'comentar'])->name('scripts.comentar');
    });

    // Exportar e importar: cada uno lo suyo (o lo que ve), en un archivo JSON.
    Route::get('respaldo', [RespaldoController::class, 'index'])->name('respaldo');
    Route::get('respaldo/exportar', [RespaldoController::class, 'exportar'])->name('respaldo.exportar');
    Route::post('respaldo/importar', [RespaldoController::class, 'importar'])->name('respaldo.importar');
    Route::get('playlists/{playlist}/exportar', [RespaldoController::class, 'playlist'])->name('playlists.exportar');
    Route::get('carpetas/{carpeta}/exportar', [RespaldoController::class, 'carpeta'])->name('carpetas.exportar');
    Route::get('scripts/{script}/exportar', [RespaldoController::class, 'script'])->name('scripts.exportar');
});

// Guardar sin conexión: el editor o el admin del lugar donde está (y el superadmin).
Route::middleware(['auth', 'verified', 'aprobado', 'editor'])->group(function () {
    // Lo que está sólo en la nube se trae a una copia temporal que se borra
    // apenas el dispositivo (o la descarga del superadmin) la bajó.
    Route::post('pistas/{pista}/temporal', [AudioController::class, 'prepararTemporal'])->middleware('throttle:traer')->name('pistas.temporal');
    Route::delete('pistas/{pista}/temporal', [AudioController::class, 'borrarTemporal'])->name('pistas.temporal.destroy');

    // Lo guardado en este dispositivo para escuchar sin conexión. La página no
    // trae datos del servidor: los lee de la caché del navegador.
    Route::inertia('dispositivo', 'Dispositivo')->name('dispositivo');
});

// Administrar un lugar: el superadmin, o el admin del Centro donde está (que
// sólo toca su Centro: lo controla cada controlador).
Route::middleware(['auth', 'verified', 'aprobado', 'admin'])->group(function () {
    // Subir CDs y corregir el catálogo (el admin de un Centro, lo que se ve en su Centro).
    Route::patch('albums/{album}', [AlbumController::class, 'update'])->name('albums.update');
    Route::delete('albums/{album}', [AlbumController::class, 'destroy'])->name('albums.destroy');
    Route::post('albums/{album}/portada', [AlbumController::class, 'subirPortada'])->name('albums.portada.update');
    Route::patch('pistas/{pista}', [PistaController::class, 'update'])->name('pistas.update');
    Route::delete('pistas/{pista}', [PistaController::class, 'destroy'])->name('pistas.destroy');

    // Qué lugares ven cada álbum, playlist y script.
    Route::put('albums/{album}/lugares', [HabilitarController::class, 'album'])->name('albums.lugares');
    Route::put('carpetas/{carpeta}/lugares', [HabilitarController::class, 'carpeta'])->name('carpetas.lugares');
    Route::post('carpetas/{carpeta}/lugares/completar', [HabilitarController::class, 'completarCarpeta'])->name('carpetas.lugares.completar');
    Route::put('playlists/{playlist}/lugares', [HabilitarController::class, 'playlist'])->name('playlists.lugares');
    Route::post('playlists/{playlist}/lugares/completar', [HabilitarController::class, 'completarPlaylist'])->name('playlists.lugares.completar');
    Route::put('scripts/{script}/lugares', [HabilitarController::class, 'script'])->name('scripts.lugares');
    Route::post('scripts/{script}/lugares/completar', [HabilitarController::class, 'completarScript'])->name('scripts.lugares.completar');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('subir', [SubirController::class, 'index'])->name('subir');
        Route::post('subir', [SubirController::class, 'store'])->name('subir.store');

        Route::get('usuarios', [UsuariosController::class, 'index'])->name('usuarios');
        Route::patch('usuarios/{usuario}/estado', [UsuariosController::class, 'estado'])->name('usuarios.estado');
        Route::patch('usuarios/{usuario}/rol', [UsuariosController::class, 'rol'])->name('usuarios.rol');
        Route::put('usuarios/{usuario}/lugares', [UsuariosController::class, 'lugares'])->name('usuarios.lugares');

        Route::get('lugares', [LugaresController::class, 'index'])->name('lugares');
        Route::get('lugares/{lugar}', [LugaresController::class, 'show'])->name('lugares.show');
        Route::put('lugares/{lugar}/{tipo}', [LugaresController::class, 'habilitar'])
            ->whereIn('tipo', ['albums', 'carpetas', 'playlists', 'scripts', 'personas'])
            ->name('lugares.habilitar');
    });
});

// Lo global: la nube, traer y liberar, los lugares, las descargas y quién es
// superadmin. Sólo el superadmin.
Route::middleware(['auth', 'verified', 'aprobado', 'superadmin'])->group(function () {
    Route::post('albums/{album}/liberar', [AlbumController::class, 'liberar'])->name('albums.liberar');

    // Descargas. Lo que está sólo en la nube se trae a una copia temporal que
    // se borra apenas se descargó.
    Route::get('pistas/{pista}/descargar', [AudioController::class, 'descargar'])->name('pistas.descargar');
    Route::get('albums/{album}/descargar', [AudioController::class, 'descargarAlbum'])->name('albums.descargar');

    Route::prefix('admin')->name('admin.')->group(function () {

        Route::get('nube', [NubeController::class, 'index'])->name('nube');
        Route::post('nube', [NubeController::class, 'store'])->name('nube.store');
        Route::patch('nube/{fuente}', [NubeController::class, 'update'])->name('nube.update');
        Route::delete('nube/{fuente}', [NubeController::class, 'destroy'])->name('nube.destroy');
        Route::post('nube/{fuente}/probar', [NubeController::class, 'probar'])->name('nube.probar');
        Route::get('nube/{fuente}/explorar', [NubeController::class, 'explorar'])->name('nube.explorar');
        Route::post('nube/{fuente}/importar', [NubeController::class, 'importar'])->name('nube.importar');
        Route::post('albums/{album}/leer', [NubeController::class, 'leer'])->name('nube.leer');

        Route::patch('usuarios/{usuario}/superadmin', [UsuariosController::class, 'superadmin'])->name('usuarios.superadmin');

        // El registro de cambios: quién cambió qué y cuándo.
        Route::get('actividad', [ActividadController::class, 'index'])->name('actividad');
        // Estadísticas de uso por persona y por lugar.
        Route::get('estadisticas', [EstadisticasController::class, 'index'])->name('estadisticas');

        // Los backups de toda la app. {archivo} sólo puede ser un nombre de backup: nunca una ruta.
        Route::get('backups', [BackupsController::class, 'index'])->name('backups');
        Route::post('backups', [BackupsController::class, 'store'])->name('backups.store');
        Route::post('backups/subir', [BackupsController::class, 'subir'])->name('backups.subir');
        Route::patch('backups/programa', [BackupsController::class, 'programar'])->name('backups.programar');
        Route::get('backups/{archivo}', [BackupsController::class, 'show'])->where('archivo', Backups::PATRON)->name('backups.show');
        Route::get('backups/{archivo}/descargar', [BackupsController::class, 'descargar'])->where('archivo', Backups::PATRON)->name('backups.descargar');
        Route::post('backups/{archivo}/restaurar', [BackupsController::class, 'restaurar'])->where('archivo', Backups::PATRON)->name('backups.restaurar');
        Route::delete('backups/{archivo}', [BackupsController::class, 'destroy'])->where('archivo', Backups::PATRON)->name('backups.destroy');

        Route::post('lugares', [LugaresController::class, 'store'])->name('lugares.store');
        Route::patch('lugares/{lugar}', [LugaresController::class, 'update'])->name('lugares.update');
        Route::delete('lugares/{lugar}', [LugaresController::class, 'destroy'])->name('lugares.destroy');
        Route::post('lugares/{lugar}/logo', [LugaresController::class, 'subirLogo'])->name('lugares.logo.subir');
        Route::delete('lugares/{lugar}/logo', [LugaresController::class, 'quitarLogo'])->name('lugares.logo.quitar');
    });
});

require __DIR__.'/settings.php';
