<?php

namespace App\Http\Controllers;

use App\Backups\ArmarArchivo;
use App\Backups\Importar;
use App\Models\Carpeta;
use App\Models\Playlist;
use App\Models\Script;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * Exportar e importar: cada uno saca a un archivo lo suyo (o una playlist,
 * una carpeta o un script que ve) y lo vuelve a cargar como copias propias y
 * privadas. Los backups de toda la app son otra cosa (Admin\BackupsController).
 */
class RespaldoController extends Controller
{
    public function index(Request $request): \Inertia\Response
    {
        $usuario = $this->usuario($request);
        $carpetas = Carpeta::query()->where('user_id', $usuario->id)->pluck('id');
        $playlists = Playlist::query()
            ->where(fn ($q) => $q->where('user_id', $usuario->id)->orWhereIn('carpeta_id', $carpetas))
            ->pluck('es_grupo');

        // Lo mismo que entra en «Exportar todo lo mío» (ArmarArchivo::todoLoMio).
        return Inertia::render('Respaldo', [
            'mio' => [
                'carpetas' => $carpetas->count(),
                'playlists' => $playlists->reject(fn ($g) => (bool) $g)->count(),
                'grupos' => $playlists->filter(fn ($g) => (bool) $g)->count(),
                'scripts' => Script::query()->where('user_id', $usuario->id)->count(),
            ],
        ]);
    }

    /** Todo lo mío, en un archivo. */
    public function exportar(Request $request, ArmarArchivo $armar): Response
    {
        $usuario = $this->usuario($request);

        return $this->descargar($armar->todoLoMio($usuario), "Todo lo de {$usuario->name}");
    }

    public function playlist(Request $request, Playlist $playlist, ArmarArchivo $armar): Response
    {
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($this->usuario($request)));

        return $this->descargar($armar->uno($playlist), $playlist->nombre);
    }

    public function carpeta(Request $request, Carpeta $carpeta, ArmarArchivo $armar): Response
    {
        $this->soloSiLoPuedeVer($carpeta->esVisiblePara($this->usuario($request)));

        return $this->descargar($armar->uno($carpeta), $carpeta->nombre);
    }

    public function script(Request $request, Script $script, ArmarArchivo $armar): Response
    {
        $this->soloSiLoPuedeVer($script->esVisiblePara($this->usuario($request)));

        return $this->descargar($armar->uno($script), $script->nombre);
    }

    /** Carga un archivo: lo elegido entra como copias nuevas, mías y privadas. */
    public function importar(Request $request, Importar $importar): RedirectResponse
    {
        $request->validate([
            'archivo' => ['required', 'file', 'max:'.Importar::MAXIMO_KB],
            'elegidos' => ['nullable', 'array'],
            'elegidos.carpetas' => ['nullable', 'array'],
            'elegidos.carpetas.*' => ['integer'],
            'elegidos.playlists' => ['nullable', 'array'],
            'elegidos.playlists.*' => ['integer'],
            'elegidos.scripts' => ['nullable', 'array'],
            'elegidos.scripts.*' => ['integer'],
        ], [
            'archivo.required' => 'Elegí un archivo.',
            'archivo.max' => 'El archivo es demasiado grande (hasta 5 MB).',
        ]);

        $datos = Importar::leer((string) $request->file('archivo')?->get());

        $elegidos = null;
        if ($request->has('elegidos')) {
            $elegidos = [];
            foreach (['carpetas', 'playlists', 'scripts'] as $tipo) {
                $elegidos[$tipo] = array_map('intval', (array) $request->input("elegidos.{$tipo}", []));
            }
        }

        $cuenta = $importar($this->usuario($request), $datos, $elegidos);

        Inertia::flash('toast', [
            'type' => $cuenta['faltan'] > 0 ? 'warning' : 'success',
            'message' => self::mensaje($cuenta),
        ]);

        return back();
    }

    /**
     * «Se importaron 3 playlists y 1 carpeta. 2 temas no se encontraron.»
     *
     * @param  array{carpetas: int, playlists: int, grupos: int, scripts: int, faltan: int}  $cuenta
     */
    public static function mensaje(array $cuenta): string
    {
        $partes = array_values(array_filter([
            self::cuantos($cuenta['playlists'], 'playlist', 'playlists'),
            self::cuantos($cuenta['grupos'], 'grupo', 'grupos'),
            self::cuantos($cuenta['carpetas'], 'carpeta', 'carpetas'),
            self::cuantos($cuenta['scripts'], 'script', 'scripts'),
        ]));

        if ($partes === []) {
            return 'No había nada elegido para importar.';
        }

        $ultima = array_pop($partes);
        $lista = $partes === [] ? $ultima : implode(', ', $partes)." y {$ultima}";
        $total = $cuenta['playlists'] + $cuenta['grupos'] + $cuenta['carpetas'] + $cuenta['scripts'];
        $mensaje = ($total === 1 ? 'Se importó ' : 'Se importaron ').$lista.'. Lo importado es tuyo y privado.';

        if ($cuenta['faltan'] > 0) {
            $mensaje .= ' '.($cuenta['faltan'] === 1
                ? 'Un tema no se encontró (o no lo tenés habilitado) y quedó afuera.'
                : "{$cuenta['faltan']} temas no se encontraron (o no los tenés habilitados) y quedaron afuera.");
        }

        return $mensaje;
    }

    private static function cuantos(int $n, string $uno, string $varios): ?string
    {
        return match (true) {
            $n === 0 => null,
            $n === 1 => "1 {$uno}",
            default => "{$n} {$varios}",
        };
    }

    /** @param  array<string, mixed>  $datos */
    private function descargar(array $datos, string $nombre): Response
    {
        $limpio = trim((string) preg_replace('~[\\\\/:*?"<>|\x00-\x1f]+~u', '-', $nombre), ' .-') ?: 'Puya';
        $archivo = "Puya - {$limpio} - ".now()->format('Y-m-d').'.json';
        $ascii = (string) preg_replace('/[^\x20-\x7e]/', '_', $archivo);

        return response(
            (string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            200,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="'.str_replace('"', '', $ascii).'"; filename*=UTF-8\'\''.rawurlencode($archivo),
            ],
        );
    }
}
