<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Fuente;
use App\Models\User;
use App\Nube\ArchivoEnLaNube;
use App\Nube\ImportarCarpeta;
use App\Nube\LeerTagsDeLaNube;
use App\Nube\RutaDeRclone;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Las nubes de donde se importan álbumes, y el explorador para elegir qué CDs
 * sumar a la biblioteca.
 */
class NubeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Nube', [
            'fuentes' => Fuente::query()
                ->withCount('albums')
                ->orderBy('nombre')
                ->get()
                ->map(fn (Fuente $f) => [
                    'id' => $f->id,
                    'nombre' => $f->nombre,
                    'tipo' => $f->tipo,
                    'ruta' => $f->ruta,
                    'albums' => $f->albums_count,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fuente = Fuente::create($this->validar($request));
        Actividad::registrar($this->usuario($request), $fuente, 'Agregó la nube');

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se agregó «{$fuente->nombre}». Probá la conexión antes de importar."]);

        return back();
    }

    public function update(Request $request, Fuente $fuente): RedirectResponse
    {
        $fuente->update($this->validar($request));
        if ($fuente->wasChanged()) {
            Actividad::registrar($this->usuario($request), $fuente, 'Cambió los datos de la nube');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nube actualizada.']);

        return back();
    }

    /** Saca de la biblioteca sus álbumes y las copias en el servidor. La nube no se toca. */
    public function destroy(Request $request, Fuente $fuente): RedirectResponse
    {
        $albums = $fuente->albums()->count();
        Actividad::registrar($this->usuario($request), $fuente, $albums ? "Quitó la nube y sus {$albums} álbumes de la biblioteca" : 'Quitó la nube');
        $fuente->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $albums
                ? "Se quitó la nube y sus {$albums} álbumes de la biblioteca. En la nube no se borró nada."
                : 'Se quitó la nube.',
        ]);

        return back();
    }

    /** Prueba la conexión sin importar nada: «no anda» tiene que tener un motivo concreto. */
    public function probar(Fuente $fuente): RedirectResponse
    {
        $problema = $fuente->lector()->verificar($fuente->ruta);

        Inertia::flash('toast', $problema === null
            ? ['type' => 'success', 'message' => "La conexión con «{$fuente->nombre}» anda."]
            : ['type' => 'error', 'message' => "No se pudo leer «{$fuente->nombre}»: {$problema}"]);

        return back();
    }

    /**
     * Una carpeta de la nube: sus subcarpetas (cada CD suele ser una) y cuántos
     * MP3 tiene adentro, marcando lo que ya está en la biblioteca.
     */
    public function explorar(Request $request, Fuente $fuente): Response
    {
        $ruta = trim((string) $request->query('ruta', ''), '/');
        abort_unless(RutaDeRclone::carpetaValida($ruta), 404);

        $carpetas = [];
        $mp3 = 0;
        $error = null;

        try {
            $contenido = $fuente->lector()->contenido($fuente->ruta, $ruta);

            $carpetas = collect($contenido)
                ->filter(fn (ArchivoEnLaNube $a) => $a->esCarpeta)
                ->sortBy(fn (ArchivoEnLaNube $a) => mb_strtolower($a->nombre), SORT_NATURAL)
                ->map(fn (ArchivoEnLaNube $a) => ['nombre' => $a->nombre, 'ruta' => $a->ruta])
                ->values()
                ->all();

            $mp3 = collect($contenido)->filter(fn (ArchivoEnLaNube $a) => ! $a->esCarpeta && $a->extension() === 'mp3')->count();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        // Lo que ya se importó, por ruta, para marcarlo en la lista.
        $importados = Album::query()
            ->where('fuente_id', $fuente->id)
            ->get(['id', 'titulo', 'ruta_en_nube'])
            ->mapWithKeys(fn (Album $a) => [(string) $a->ruta_en_nube => ['id' => $a->id, 'titulo' => $a->titulo]]);

        return Inertia::render('admin/Explorar', [
            'fuente' => ['id' => $fuente->id, 'nombre' => $fuente->nombre],
            'ruta' => $ruta,
            // «subcarpetas»: «carpetas» pisaría el prop compartido de la barra lateral.
            'subcarpetas' => array_map(fn (array $c) => [...$c, 'album' => $importados[$c['ruta']] ?? null], $carpetas),
            'mp3' => $mp3,
            'esteAlbum' => $importados[$ruta] ?? null,
            'error' => $error,
        ]);
    }

    /** Paso 1 de la importación: registra el álbum y sus pistas, sin bajar nada. */
    public function importar(Request $request, Fuente $fuente, ImportarCarpeta $importar): JsonResponse
    {
        $datos = $request->validate(['carpeta' => ['present', 'nullable', 'string', 'max:1024', $this->sinSalirDeLaNube(...)]]);

        /** @var User $admin */
        $admin = $request->user();

        @set_time_limit(300);

        ['album' => $album, 'nuevas' => $nuevas, 'pendientes' => $pendientes] = $importar(
            $fuente,
            (string) ($datos['carpeta'] ?? ''),
            $admin,
        );

        if ($nuevas > 0) {
            Actividad::registrar($admin, $album, "Importó {$nuevas} ".($nuevas === 1 ? 'pista' : 'pistas')." de la nube «{$fuente->nombre}»");
        }

        return response()->json([
            'album' => ['id' => $album->id, 'titulo' => $album->titulo],
            'nuevas' => $nuevas,
            'pendientes' => $pendientes,
        ]);
    }

    /** Paso 2: lee los tags de unas pocas pistas. La pantalla lo llama hasta terminar. */
    public function leer(Request $request, Album $album, LeerTagsDeLaNube $leer): JsonResponse
    {
        $datos = $request->validate([
            'pistas' => ['required', 'array', 'max:'.LeerTagsDeLaNube::MAXIMO_POR_TANDA],
            'pistas.*' => ['integer'],
        ]);

        abort_unless($album->esDeLaNube(), 404);

        @set_time_limit(300);

        $pistas = $album->pistas()->whereIn('id', $datos['pistas'])->whereNull('tags_leidos_en')->get();
        $resultado = $leer($album, $pistas);
        $album->refresh();

        return response()->json([
            ...$resultado,
            'album' => ['id' => $album->id, 'titulo' => $album->titulo, 'interprete' => $album->interprete],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        /*
         * Una carpeta del disco sólo en desarrollo: en producción le dejaría a
         * cualquier admin recorrer el disco del servidor.
         */
        $tipos = app()->isProduction() ? [Fuente::TIPO_RCLONE] : [Fuente::TIPO_RCLONE, Fuente::TIPO_LOCAL];

        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in($tipos)],
            'ruta' => [
                'required', 'string', 'max:1024',
                function (string $atributo, mixed $valor, Closure $falla) use ($request) {
                    if ($request->input('tipo') === Fuente::TIPO_RCLONE && ! RutaDeRclone::esValida((string) $valor)) {
                        $falla('Tiene que ser un remoto de rclone, como onedrive:Tarpa (sin «..»).');
                    }
                },
            ],
        ], [
            'ruta.required' => 'Falta la ruta: un remoto de rclone («onedrive:Tarpa») o una carpeta.',
            'tipo.in' => 'En producción sólo se puede conectar una nube por rclone.',
        ]);
    }

    private function sinSalirDeLaNube(string $atributo, mixed $valor, Closure $falla): void
    {
        if (! RutaDeRclone::carpetaValida((string) $valor)) {
            $falla('Esa carpeta no está adentro de la nube.');
        }
    }
}
