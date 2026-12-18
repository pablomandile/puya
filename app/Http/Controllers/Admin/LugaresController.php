<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Lugares\Habilitar;
use App\Lugares\NormalizarLogo;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Los Centros y Anexos, y desde cada uno, todo lo que se ve ahí de una sola vez.
 */
class LugaresController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Lugares', [
            'lugares' => Lugar::query()
                ->withCount(['users', 'albums', 'carpetas', 'playlists', 'scripts'])
                ->orderByRaw('tipo = ? desc', [Lugar::TIPO_CENTRO])
                ->orderBy('nombre')
                ->get()
                ->map(fn (Lugar $l) => [
                    ...$l->paraLaVista(),
                    'personas' => $l->users_count,
                    'albums' => $l->albums_count,
                    'carpetas' => $l->carpetas_count,
                    'playlists' => $l->playlists_count,
                    'scripts' => $l->scripts_count,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $lugar = Lugar::create($this->validar($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$lugar->nombre}». Ahora elegí qué se ve ahí."]);

        return redirect()->route('admin.lugares.show', $lugar);
    }

    public function update(Request $request, Lugar $lugar): RedirectResponse
    {
        $lugar->update($this->validar($request, $lugar));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lugar actualizado.']);

        return back();
    }

    public function destroy(Lugar $lugar): RedirectResponse
    {
        $lugar->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró «{$lugar->nombre}». Nada de su contenido se borró."]);

        return redirect()->route('admin.lugares');
    }

    /**
     * Subir o cambiar el logo. Se guarda como PNG chico, con su transparencia.
     */
    public function subirLogo(Request $request, Lugar $lugar, NormalizarLogo $normalizar): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'logo.image' => 'El archivo tiene que ser una imagen.',
            'logo.mimes' => 'Tiene que ser un jpg, un png o un webp.',
            'logo.max' => 'El logo no puede pesar más de 4 MB.',
        ]);

        $archivo = $request->file('logo');
        $png = $archivo instanceof UploadedFile
            ? $normalizar((string) file_get_contents((string) $archivo->getRealPath()))
            : null;

        if ($png === null) {
            return back()->withErrors(['logo' => 'No pude leer esa imagen. Probá con otra.']);
        }

        $ruta = "lugares/lugar-{$lugar->id}.png";
        Storage::disk('local')->put($ruta, $png);

        $lugar->forceFill(['logo' => $ruta]);
        // Aunque la ruta sea la misma, la fecha cambia el ?v= de la URL.
        $lugar->touch();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo actualizado.']);

        return back();
    }

    public function quitarLogo(Lugar $lugar): RedirectResponse
    {
        if ($lugar->logo) {
            Storage::disk('local')->delete($lugar->logo);
            $lugar->forceFill(['logo' => null])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se quitó el logo.']);

        return back();
    }

    public function show(Lugar $lugar): Response
    {
        return Inertia::render('admin/Lugar', [
            'lugar' => $lugar->paraLaVista(),
            // Bajo «opciones»: «playlists», «carpetas» y «scripts» sueltos pisarían
            // los props compartidos de la barra lateral.
            'opciones' => [
                'albums' => Album::query()
                    ->orderByRaw('interprete is null')->orderBy('interprete')->orderBy('titulo')
                    ->get(['id', 'titulo', 'interprete'])
                    ->map(fn (Album $a) => ['id' => $a->id, 'nombre' => $a->titulo, 'detalle' => $a->interprete]),
                'carpetas' => Carpeta::query()->with('user:id,name')->withCount('playlists')->orderBy('nombre')->get()
                    ->map(fn (Carpeta $c) => [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                        'detalle' => $c->user->name.' · '.$c->playlists_count.' '.($c->playlists_count === 1 ? 'playlist' : 'playlists'),
                    ]),
                // Sólo las sueltas: las de una carpeta se ven por la carpeta.
                'playlists' => Playlist::query()->whereNull('carpeta_id')->with('user:id,name')->orderBy('nombre')->get()
                    ->map(fn (Playlist $p) => ['id' => $p->id, 'nombre' => $p->nombre, 'detalle' => $p->user->name]),
                'scripts' => Script::query()->with('user:id,name')->orderBy('nombre')->get()
                    ->map(fn (Script $s) => ['id' => $s->id, 'nombre' => $s->nombre, 'detalle' => $s->user->name]),
                'personas' => User::query()->orderBy('name')->get()
                    ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name, 'detalle' => $u->email]),
            ],
            'elegidos' => [
                'albums' => $lugar->albums()->pluck('albums.id'),
                'carpetas' => $lugar->carpetas()->pluck('carpetas.id'),
                'playlists' => $lugar->playlists()->pluck('playlists.id'),
                'scripts' => $lugar->scripts()->pluck('scripts.id'),
                'personas' => $lugar->users()->pluck('users.id'),
            ],
        ]);
    }

    /**
     * Guarda una pestaña entera: la lista de lo que queda tildado.
     */
    public function habilitar(Request $request, Lugar $lugar, string $tipo, Habilitar $habilitar): RedirectResponse
    {
        $tablas = ['albums' => 'albums', 'carpetas' => 'carpetas', 'playlists' => 'playlists', 'scripts' => 'scripts', 'personas' => 'users'];
        abort_unless(isset($tablas[$tipo]), 404);
        $tabla = $tablas[$tipo];

        $datos = $request->validate([
            'ids' => ['present', 'array'],
            'ids.*' => ['integer', Rule::exists($tabla, 'id')],
        ]);

        $ids = array_values(array_unique(array_map(intval(...), $datos['ids'])));
        $sumados = 0;

        if ($tipo === 'carpetas') {
            $sumados = $habilitar->carpetasDeLugar($lugar, $ids);
        } elseif ($tipo === 'playlists') {
            $sumados = $habilitar->playlistsDeLugar($lugar, $ids);
        } elseif ($tipo === 'scripts') {
            $sumados = $habilitar->scriptsDeLugar($lugar, $ids);
        } elseif ($tipo === 'albums') {
            $lugar->albums()->sync($ids);
        } else {
            $lugar->users()->sync($ids);
        }

        $mensaje = 'Guardado.';

        if ($sumados > 0) {
            $mensaje .= $sumados === 1
                ? ' También se habilitó 1 álbum de sus temas.'
                : " También se habilitaron {$sumados} álbumes de sus temas.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    /**
     * @return array{nombre: string, tipo: string}
     */
    private function validar(Request $request, ?Lugar $lugar = null): array
    {
        $request->merge(['nombre' => trim((string) $request->input('nombre'))]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique(Lugar::class)->ignore($lugar)],
            'tipo' => ['required', Rule::in(Lugar::TIPOS)],
        ], [
            'nombre.unique' => 'Ya hay un lugar con ese nombre.',
        ]);

        return ['nombre' => (string) $datos['nombre'], 'tipo' => (string) $datos['tipo']];
    }
}
