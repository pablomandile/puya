<?php

namespace App\Http\Controllers\Admin;

use App\Backups\ArmarArchivo;
use App\Backups\Backups;
use App\Backups\Importar;
use App\Backups\Restaurar;
use App\Http\Controllers\Controller;
use App\Models\Actividad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Los backups de toda la app (sólo el superadmin): la lista, cada cuánto se
 * hacen y cuántos se guardan, hacer uno ya, bajarlo, subir uno, y restaurar
 * todo o una parte.
 */
class BackupsController extends Controller
{
    public function index(Backups $backups): Response
    {
        return Inertia::render('admin/Backups', [
            'backups' => $backups->listar(),
            'programa' => $backups->programa(),
            'proximo' => $backups->proximo()?->toDateString(),
        ]);
    }

    public function store(Request $request, Backups $backups): RedirectResponse
    {
        $archivo = $backups->hacer(Backups::MANUAL);
        Actividad::registrarBackup($this->usuario($request), $archivo, 'Hizo un backup');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se hizo el backup.']);

        return back();
    }

    public function descargar(Backups $backups, string $archivo): BinaryFileResponse
    {
        return response()->download($backups->rutaAbsoluta($archivo), "Puya - {$archivo}", ['Content-Type' => 'application/json']);
    }

    /** Un backup bajado antes (o de otra instalación de Puya) vuelve a la lista. */
    public function subir(Request $request, Backups $backups): RedirectResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'max:'.Importar::MAXIMO_KB]],
            ['archivo.required' => 'Elegí un archivo.', 'archivo.max' => 'El archivo es demasiado grande (hasta 5 MB).'],
        );

        $datos = Importar::leer((string) $request->file('archivo')?->get());

        if ($datos['tipo'] !== ArmarArchivo::BACKUP) {
            throw ValidationException::withMessages(['archivo' => 'Es una exportación, no un backup: se carga desde «Exportar e importar».']);
        }

        $archivo = $backups->guardarSubido($datos);
        Actividad::registrarBackup($this->usuario($request), $archivo, 'Subió un backup');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se subió el backup del '.Restaurar::fecha(['creado' => $datos['creado']]).'.']);

        return back();
    }

    public function destroy(Request $request, Backups $backups, string $archivo): RedirectResponse
    {
        $backups->rutaAbsoluta($archivo);
        $backups->borrar($archivo);
        Actividad::registrarBackup($this->usuario($request), $archivo, 'Borró el backup');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se borró el backup.']);

        return back();
    }

    public function programar(Request $request, Backups $backups): RedirectResponse
    {
        $datos = $request->validate([
            'activo' => ['required', 'boolean'],
            'cada_dias' => ['required', 'integer', 'min:1', 'max:90'],
            'guardar' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $backups->programar([
            'activo' => (bool) $datos['activo'],
            'cada_dias' => (int) $datos['cada_dias'],
            'guardar' => (int) $datos['guardar'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $datos['activo']
            ? "Listo: un backup cada {$datos['cada_dias']} días, y se guardan los últimos {$datos['guardar']}."
            : 'Listo: los backups automáticos quedaron apagados.']);

        return back();
    }

    /** Lo que tiene un backup y cómo está cada cosa hoy, para elegir qué restaurar. */
    public function show(Backups $backups, Restaurar $restaurar, string $archivo): Response
    {
        $datos = $backups->leer($archivo);

        return Inertia::render('admin/Restaurar', [
            'backup' => [
                'archivo' => $archivo,
                'creado' => $datos['creado'],
                'original' => $datos['original'] ?? null,
                'motivo' => $datos['motivo'] ?? Backups::MANUAL,
            ],
            // No «playlists» ni «carpetas» sueltas: pisarían las de la barra lateral (props compartidas).
            'contenido' => $restaurar->comparar($datos),
        ]);
    }

    public function restaurar(Request $request, Backups $backups, Restaurar $restaurar, string $archivo): RedirectResponse
    {
        $datos = $backups->leer($archivo);

        $elegidos = $request->validate([
            'carpetas' => ['present', 'array'],
            'carpetas.*' => ['integer'],
            'playlists' => ['present', 'array'],
            'playlists.*' => ['integer'],
            'scripts' => ['present', 'array'],
            'scripts.*' => ['integer'],
        ]);

        if ($elegidos['carpetas'] === [] && $elegidos['playlists'] === [] && $elegidos['scripts'] === []) {
            throw ValidationException::withMessages(['elegidos' => 'Elegí qué restaurar.']);
        }

        $cuenta = $restaurar($this->usuario($request), $archivo, $datos, [
            'carpetas' => array_map('intval', $elegidos['carpetas']),
            'playlists' => array_map('intval', $elegidos['playlists']),
            'scripts' => array_map('intval', $elegidos['scripts']),
        ]);

        $total = $cuenta['carpetas'] + $cuenta['playlists'] + $cuenta['scripts'];
        $mensaje = ($total === 1 ? 'Se restauró 1 cosa' : "Se restauraron {$total} cosas").' del backup del '.Restaurar::fecha($datos).'.';
        if ($cuenta['faltan'] > 0) {
            $mensaje .= $cuenta['faltan'] === 1
                ? ' Un tema ya no está en el catálogo y no pudo volver.'
                : " {$cuenta['faltan']} temas ya no están en el catálogo y no pudieron volver.";
        }
        $mensaje .= ' Antes se guardó un backup de cómo estaba todo.';

        Inertia::flash('toast', ['type' => $cuenta['faltan'] > 0 ? 'warning' : 'success', 'message' => $mensaje]);

        return to_route('admin.backups');
    }
}
