<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Lugares\Habilitar;
use App\Lugares\NormalizarLogo;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Los Centros y Anexos, y desde cada uno, todo lo que se ve ahí de una sola vez.
 *
 * El superadmin los crea, los cambia y maneja todos. El admin de un Centro
 * sólo entra al suyo: elige qué se ve ahí y quién está.
 */
class LugaresController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $yo */
        $yo = $request->user();

        if (! $yo->esSuperadmin()) {
            return $yo->lugarActual !== null
                ? redirect()->route('admin.lugares.show', $yo->lugarActual)
                : redirect()->route('inicio');
        }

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
        Actividad::registrar($this->usuario($request), $lugar, $lugar->tipo === Lugar::TIPO_CENTRO ? 'Creó el Centro' : 'Creó el Anexo');

        // Un Centro nuevo arranca viendo todos los álbumes, como los demás Centros.
        if ($lugar->tipo === Lugar::TIPO_CENTRO) {
            $lugar->albums()->sync(Album::query()->pluck('id')->all());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $lugar->tipo === Lugar::TIPO_CENTRO
            ? "Se creó «{$lugar->nombre}». Ya ve todos los álbumes; elegí qué más se ve ahí."
            : "Se creó «{$lugar->nombre}». Ahora elegí qué se ve ahí."]);

        return redirect()->route('admin.lugares.show', $lugar);
    }

    public function update(Request $request, Lugar $lugar): RedirectResponse
    {
        $eraCentro = $lugar->tipo === Lugar::TIPO_CENTRO;
        $datos = $this->validar($request, $lugar);
        $nombreAnterior = $lugar->nombre;
        $lugar->update($datos);

        $que = array_filter([
            $lugar->wasChanged('nombre') ? "le cambió el nombre (era «{$nombreAnterior}»)" : null,
            $lugar->wasChanged('tipo') ? 'lo pasó a '.($lugar->tipo === Lugar::TIPO_CENTRO ? 'Centro' : 'Anexo') : null,
        ]);
        if ($que !== []) {
            Actividad::registrar($this->usuario($request), $lugar, ucfirst(implode(' y ', $que)));
        }
        $mensaje = 'Lugar actualizado.';

        // En un Anexo todos son coordinadores: quien era editor o admin ahí deja de serlo.
        if ($eraCentro && $datos['tipo'] === Lugar::TIPO_ANEXO) {
            $bajados = DB::table('lugar_user')
                ->where('lugar_id', $lugar->id)
                ->where('rol', '!=', User::ROL_COORDINADOR)
                ->update(['rol' => User::ROL_COORDINADOR]);

            if ($bajados > 0) {
                $mensaje .= $bajados === 1
                    ? ' Ahora es un Anexo: 1 persona pasó a coordinador.'
                    : " Ahora es un Anexo: {$bajados} personas pasaron a coordinador.";
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    public function destroy(Request $request, Lugar $lugar): RedirectResponse
    {
        Actividad::registrar($this->usuario($request), $lugar, 'Borró el lugar');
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
        Actividad::registrar($this->usuario($request), $lugar, 'Cambió el logo');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo actualizado.']);

        return back();
    }

    public function quitarLogo(Request $request, Lugar $lugar): RedirectResponse
    {
        if ($lugar->logo) {
            Storage::disk('local')->delete($lugar->logo);
            $lugar->forceFill(['logo' => null])->save();
            Actividad::registrar($this->usuario($request), $lugar, 'Quitó el logo');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se quitó el logo.']);

        return back();
    }

    public function show(Request $request, Lugar $lugar): Response
    {
        $this->soloSiLoAdministra($request, $lugar);

        return Inertia::render('admin/Lugar', [
            'lugar' => $lugar->paraLaVista(),
            'puedeEditarlo' => $this->usuario($request)->esSuperadmin(),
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
        $this->soloSiLoAdministra($request, $lugar);

        $tablas = ['albums' => 'albums', 'carpetas' => 'carpetas', 'playlists' => 'playlists', 'scripts' => 'scripts', 'personas' => 'users'];
        abort_unless(isset($tablas[$tipo]), 404);
        $tabla = $tablas[$tipo];

        $datos = $request->validate([
            'ids' => ['present', 'array'],
            'ids.*' => ['integer', Rule::exists($tabla, 'id')],
        ]);

        $ids = array_values(array_unique(array_map(intval(...), $datos['ids'])));
        $sumados = 0;
        $relacion = fn () => match ($tipo) {
            'albums' => $lugar->albums(),
            'carpetas' => $lugar->carpetas(),
            'playlists' => $lugar->playlists(),
            'scripts' => $lugar->scripts(),
            default => $lugar->users(),
        };
        $habia = array_map(intval(...), $relacion()->pluck("{$tabla}.id")->all());

        if ($tipo === 'carpetas') {
            $sumados = $habilitar->carpetasDeLugar($lugar, $ids);
        } elseif ($tipo === 'playlists') {
            $sumados = $habilitar->playlistsDeLugar($lugar, $ids);
        } elseif ($tipo === 'scripts') {
            $sumados = $habilitar->scriptsDeLugar($lugar, $ids);
        } elseif ($tipo === 'albums') {
            $lugar->albums()->sync($ids);
        } else {
            // El admin de un Centro sólo suma cuentas aprobadas (ver UsuariosController::lugares).
            if (! $this->usuario($request)->esSuperadmin()) {
                $antes = array_map(intval(...), $lugar->users()->pluck('users.id')->all());
                $nuevos = array_diff($ids, $antes);
                abort_if(
                    $nuevos !== [] && User::query()->whereKey($nuevos)->where('estado', '!=', User::ESTADO_APROBADO)->exists(),
                    422,
                    'Sólo se suman al Centro cuentas ya aprobadas.',
                );
            }

            // Quien sigue conserva su rol; quien entra, entra como coordinador.
            $lugar->users()->sync($ids);
        }

        $hay = array_map(intval(...), $relacion()->pluck("{$tabla}.id")->all());
        $this->anotarPestania($request, $lugar, $tipo, count(array_diff($hay, $habia)), count(array_diff($habia, $hay)));

        $mensaje = 'Guardado.';

        if ($sumados > 0) {
            $mensaje .= $sumados === 1
                ? ' También se habilitó 1 álbum de sus temas.'
                : " También se habilitaron {$sumados} álbumes de sus temas.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    /** Al registro: «Sumó 3 álbumes y sacó 1», «Sumó 2 personas». */
    private function anotarPestania(Request $request, Lugar $lugar, string $tipo, int $sumo, int $saco): void
    {
        if ($sumo === 0 && $saco === 0) {
            return;
        }

        $nombres = [
            'albums' => ['álbum', 'álbumes'],
            'carpetas' => ['carpeta', 'carpetas'],
            'playlists' => ['playlist', 'playlists'],
            'scripts' => ['script', 'scripts'],
            'personas' => ['persona', 'personas'],
        ][$tipo];
        $cuantos = fn (int $n) => $n.' '.$nombres[$n === 1 ? 0 : 1];

        $partes = array_filter([
            $sumo > 0 ? 'sumó '.$cuantos($sumo) : null,
            $saco > 0 ? 'sacó '.$cuantos($saco) : null,
        ]);

        Actividad::registrar($this->usuario($request), $lugar, ucfirst(implode(' y ', $partes)));
    }

    /** El superadmin, cualquiera; el admin de un Centro, sólo el suyo. */
    private function soloSiLoAdministra(Request $request, Lugar $lugar): void
    {
        abort_unless($this->usuario($request)->administraElLugar($lugar), 404);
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
