<?php

namespace App\Backups;

use App\Models\Actividad;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistBloque;
use App\Models\PlaylistItem;
use App\Models\Script;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Importa un archivo de Puya (una exportación o un backup): todo entra como
 * copias nuevas de quien importa, privadas y con los mismos nombres. Nunca
 * pisa nada de lo que ya hay.
 *
 * Cada tema se busca por su id, si el archivo de ese id es el mismo (hash); si
 * no, por el hash. Quien no es superadmin sólo puede sumar temas que puede
 * escuchar. Los que no se encuentran se saltean y se cuentan.
 */
class Importar
{
    /** El archivo más grande que se acepta, en KB. */
    public const MAXIMO_KB = 5120;

    /**
     * Lee y valida el JSON de un archivo de Puya. Los errores van a `$campo`.
     *
     * @return array<string, mixed>
     */
    public static function leer(string $contenido, string $campo = 'archivo'): array
    {
        $datos = json_decode($contenido, true);

        if (! is_array($datos) || ($datos['formato'] ?? null) !== ArmarArchivo::FORMATO) {
            throw ValidationException::withMessages([$campo => 'No es un archivo de Puya.']);
        }

        if (! is_int($datos['version'] ?? null) || $datos['version'] > ArmarArchivo::VERSION) {
            throw ValidationException::withMessages([$campo => 'El archivo es de una versión de Puya más nueva: no se puede leer.']);
        }

        $validador = Validator::make($datos, [
            'tipo' => ['required', 'in:'.ArmarArchivo::EXPORTACION.','.ArmarArchivo::BACKUP],
            'creado' => ['required', 'date'],
            'pistas' => ['present', 'array'],
            'pistas.*.hash' => ['nullable', 'string', 'max:128'],
            'carpetas' => ['present', 'array'],
            'carpetas.*.id' => ['required', 'integer'],
            'carpetas.*.nombre' => ['required', 'string', 'max:255'],
            'playlists' => ['present', 'array'],
            'playlists.*.id' => ['required', 'integer'],
            'playlists.*.nombre' => ['required', 'string', 'max:255'],
            'playlists.*.descripcion' => ['nullable', 'string', 'max:1000'],
            'playlists.*.es_grupo' => ['required', 'boolean'],
            'playlists.*.carpeta_id' => ['nullable', 'integer'],
            'playlists.*.bloques' => ['present', 'array'],
            'playlists.*.bloques.*.id' => ['required', 'integer'],
            'playlists.*.bloques.*.padre_id' => ['nullable', 'integer'],
            'playlists.*.bloques.*.nombre' => ['required', 'string', 'max:100'],
            'playlists.*.items' => ['present', 'array'],
            'playlists.*.items.*.id' => ['required', 'integer'],
            'playlists.*.items.*.bloque_id' => ['nullable', 'integer'],
            'playlists.*.items.*.pista_id' => ['nullable', 'integer', 'required_without:playlists.*.items.*.pausa_seg'],
            'playlists.*.items.*.desde_seg' => ['nullable', 'integer', 'min:0'],
            'playlists.*.items.*.hasta_seg' => ['nullable', 'integer', 'min:0'],
            'playlists.*.items.*.pausa_seg' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'playlists.*.items.*.pausa_nota' => ['nullable', 'string', 'max:255'],
            'playlists.*.items.*.posicion' => ['required', 'integer'],
            'scripts' => ['present', 'array'],
            'scripts.*.id' => ['required', 'integer'],
            'scripts.*.nombre' => ['required', 'string', 'max:255'],
            'scripts.*.notas_inicio' => ['nullable', 'string', 'max:20000'],
            'scripts.*.notas_fin' => ['nullable', 'string', 'max:20000'],
            'scripts.*.bloques' => ['present', 'array'],
            'scripts.*.bloques.*.titulo' => ['required', 'string', 'max:255'],
            'scripts.*.bloques.*.playlist_id' => ['nullable', 'integer'],
            'scripts.*.bloques.*.lineas' => ['present', 'array'],
            'scripts.*.bloques.*.lineas.*.pista_id' => ['nullable', 'integer'],
            'scripts.*.bloques.*.lineas.*.desde_seg' => ['nullable', 'integer', 'min:0'],
            'scripts.*.bloques.*.lineas.*.hasta_seg' => ['nullable', 'integer', 'min:0'],
            'scripts.*.bloques.*.lineas.*.es_pausa' => ['required', 'boolean'],
            'scripts.*.bloques.*.lineas.*.titulo' => ['required', 'string', 'max:255'],
            'scripts.*.bloques.*.lineas.*.interprete' => ['nullable', 'string', 'max:255'],
            'scripts.*.bloques.*.lineas.*.album' => ['nullable', 'string', 'max:255'],
            'scripts.*.bloques.*.lineas.*.duracion_seg' => ['nullable', 'integer', 'min:0'],
            'scripts.*.bloques.*.lineas.*.comentario' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validador->fails()) {
            throw ValidationException::withMessages([$campo => 'El archivo está dañado o incompleto: no se puede importar.']);
        }

        return $datos;
    }

    /**
     * @param  array<string, mixed>  $archivo  lo que devolvió leer()
     * @param  array{carpetas?: array<int, int>, playlists?: array<int, int>, scripts?: array<int, int>}|null  $elegidos  ids del archivo; null, todo
     * @return array{carpetas: int, playlists: int, grupos: int, scripts: int, faltan: int}
     */
    public function __invoke(User $usuario, array $archivo, ?array $elegidos = null): array
    {
        $elegido = fn (string $tipo, int $id) => $elegidos === null || in_array($id, $elegidos[$tipo] ?? [], true);

        return DB::transaction(function () use ($usuario, $archivo, $elegido) {
            $cuenta = ['carpetas' => 0, 'playlists' => 0, 'grupos' => 0, 'scripts' => 0, 'faltan' => 0];
            $pistas = $this->pistas($usuario, $archivo['pistas']);

            $carpetas = [];
            foreach ($archivo['carpetas'] as $c) {
                if (! $elegido('carpetas', (int) $c['id'])) {
                    continue;
                }

                $carpeta = Carpeta::query()->create(['user_id' => $usuario->id, 'nombre' => mb_substr($c['nombre'], 0, 100)]);
                $carpetas[(int) $c['id']] = $carpeta->id;
                $cuenta['carpetas']++;
                Actividad::registrar($usuario, $carpeta, 'Importó la carpeta desde un archivo');
            }

            $playlists = [];
            foreach ($archivo['playlists'] as $p) {
                if (! $elegido('playlists', (int) $p['id'])) {
                    continue;
                }

                $playlist = Playlist::query()->create([
                    'user_id' => $usuario->id,
                    'carpeta_id' => $carpetas[(int) ($p['carpeta_id'] ?? 0)] ?? null,
                    'nombre' => mb_substr($p['nombre'], 0, 100),
                    'descripcion' => $p['descripcion'] ?? null,
                    'es_grupo' => (bool) $p['es_grupo'],
                ]);

                $cuenta['faltan'] += $this->llenar($playlist, $p, $pistas);
                $playlists[(int) $p['id']] = $playlist->id;
                $cuenta[$playlist->es_grupo ? 'grupos' : 'playlists']++;
                Actividad::registrar($usuario, $playlist, $playlist->es_grupo ? 'Importó el grupo desde un archivo' : 'Importó la playlist desde un archivo');
            }

            foreach ($archivo['scripts'] as $s) {
                if (! $elegido('scripts', (int) $s['id'])) {
                    continue;
                }

                $script = Script::query()->create([
                    'user_id' => $usuario->id,
                    'nombre' => mb_substr($s['nombre'], 0, 150),
                    'notas_inicio' => $s['notas_inicio'] ?? null,
                    'notas_fin' => $s['notas_fin'] ?? null,
                ]);

                self::llenarScript($script, $s['bloques'], $pistas, $playlists);
                $cuenta['scripts']++;
                Actividad::registrar($usuario, $script, 'Importó el script desde un archivo');
            }

            return $cuenta;
        });
    }

    /**
     * Los bloques y los ítems de una playlist recién creada, con ids nuevos.
     * Devuelve cuántos temas no se encontraron.
     *
     * @param  array<string, mixed>  $p
     * @param  array<int, int|null>  $pistas
     */
    private function llenar(Playlist $playlist, array $p, array $pistas): int
    {
        $bloques = [];
        foreach ($p['bloques'] as $b) {
            $bloques[(int) $b['id']] = $playlist->bloques()->create(['nombre' => $b['nombre']])->id;
        }
        foreach ($p['bloques'] as $b) {
            $padre = $bloques[(int) ($b['padre_id'] ?? 0)] ?? null;
            if ($padre !== null && $padre !== $bloques[(int) $b['id']]) {
                PlaylistBloque::query()->whereKey($bloques[(int) $b['id']])->update(['padre_id' => $padre]);
            }
        }

        $items = $p['items'];
        usort($items, fn (array $a, array $b) => $a['posicion'] <=> $b['posicion']);

        $ahora = now();
        $filas = [];
        $faltan = 0;
        $posicion = 0;

        foreach ($items as $i) {
            $pista = null;
            if ($i['pista_id'] !== null) {
                $pista = $pistas[(int) $i['pista_id']] ?? null;
                if ($pista === null) {
                    $faltan++;

                    continue;
                }
            }

            $filas[] = [
                'playlist_id' => $playlist->id,
                'bloque_id' => $bloques[(int) ($i['bloque_id'] ?? 0)] ?? null,
                'pista_id' => $pista,
                'desde_seg' => $pista !== null ? ($i['desde_seg'] ?? null) : null,
                'hasta_seg' => $pista !== null ? ($i['hasta_seg'] ?? null) : null,
                'pausa_seg' => $pista === null ? (int) $i['pausa_seg'] : null,
                'pausa_nota' => $pista === null && isset($i['pausa_nota']) ? mb_substr($i['pausa_nota'], 0, 120) : null,
                'posicion' => ++$posicion,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        PlaylistItem::query()->insert($filas);
        // Un bloque cuyos temas no se encontraron queda vacío: se va.
        $playlist->podarBloques();

        return $faltan;
    }

    /**
     * Los bloques y las líneas de un script, tal cual el texto. El tema de cada
     * línea, si se encontró; la playlist de la que vino, si vino en el mismo archivo.
     *
     * @param  array<int, array<string, mixed>>  $bloques
     * @param  array<int, int|null>  $pistas  id del archivo => id de acá
     * @param  array<int, int>  $playlists  id del archivo => id de acá
     */
    public static function llenarScript(Script $script, array $bloques, array $pistas, array $playlists): void
    {
        $ahora = now();

        foreach (array_values($bloques) as $n => $b) {
            $bloque = $script->bloques()->create([
                'titulo' => mb_substr($b['titulo'], 0, 255),
                'playlist_id' => $playlists[(int) ($b['playlist_id'] ?? 0)] ?? null,
                'posicion' => $n + 1,
            ]);

            $bloque->lineas()->insert(array_map(fn (array $l, int $i) => [
                'bloque_id' => $bloque->id,
                'posicion' => $i + 1,
                'pista_id' => $l['pista_id'] !== null ? ($pistas[(int) $l['pista_id']] ?? null) : null,
                'desde_seg' => $l['desde_seg'] ?? null,
                'hasta_seg' => $l['hasta_seg'] ?? null,
                'es_pausa' => (bool) $l['es_pausa'],
                'titulo' => $l['titulo'],
                'interprete' => $l['interprete'] ?? null,
                'album' => $l['album'] ?? null,
                'duracion_seg' => $l['duracion_seg'] ?? null,
                'comentario' => $l['comentario'] ?? null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ], array_values($b['lineas']), array_keys(array_values($b['lineas']))));
        }
    }

    /**
     * Qué tema de acá es cada uno del archivo (o null si no está o no lo puede escuchar).
     *
     * @param  array<int|string, array<string, mixed>>  $diccionario
     * @return array<int, int|null>
     */
    private function pistas(User $usuario, array $diccionario): array
    {
        $hashes = array_values(array_filter(array_map(fn (array $p) => $p['hash'] ?? null, $diccionario)));
        $porHash = Pista::query()->whereIn('hash', $hashes)->orderBy('id')->get(['id', 'hash']);
        $idsPorHash = [];
        foreach ($porHash as $p) {
            $idsPorHash[$p->hash][] = $p->id;
        }

        $resultado = [];
        foreach ($diccionario as $id => $p) {
            $candidatos = $idsPorHash[$p['hash'] ?? ''] ?? [];
            // El mismo id si es el mismo archivo; si no, el primero con ese archivo.
            $resultado[(int) $id] = in_array((int) $id, $candidatos, true) ? (int) $id : ($candidatos[0] ?? null);
        }

        if (! $usuario->esSuperadmin()) {
            $si = Pista::query()->escuchablesPara($usuario)
                ->whereKey(array_values(array_filter($resultado)))->pluck('id')->flip();
            $resultado = array_map(fn (?int $id) => $id !== null && isset($si[$id]) ? $id : null, $resultado);
        }

        return $resultado;
    }
}
