<?php

namespace App\Backups;

use App\Models\Actividad;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use App\Models\Visita;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve las carpetas, playlists, grupos y scripts elegidos a como estaban en
 * un backup. Lo que se había borrado vuelve con su mismo id; lo que cambió,
 * vuelve atrás (una playlist, por su historial: se puede deshacer). Lo que se
 * creó después del backup no se toca.
 *
 * Antes de restaurar se hace un backup, por si hay que volver.
 */
class Restaurar
{
    public const IGUAL = 'igual';

    public const CAMBIO = 'cambio';

    public const BORRADA = 'borrada';

    public function __construct(private Backups $backups) {}

    /**
     * Cada cosa del backup, con cómo está hoy: igual, cambió o ya no está.
     *
     * @param  array<string, mixed>  $backup
     * @return array{carpetas: array<int, array<string, mixed>>, playlists: array<int, array<string, mixed>>, scripts: array<int, array<string, mixed>>}
     */
    public function comparar(array $backup): array
    {
        $carpetas = Carpeta::query()->with('lugares:id')->whereKey(array_column($backup['carpetas'], 'id'))->get()->keyBy('id');
        $playlists = Playlist::query()->with('lugares:id')->whereKey(array_column($backup['playlists'], 'id'))->get()->keyBy('id');
        $scripts = Script::query()->with(['lugares:id', 'bloques.lineas'])->whereKey(array_column($backup['scripts'], 'id'))->get()->keyBy('id');
        $nombreDeCarpeta = array_column($backup['carpetas'], 'nombre', 'id');
        // De quién es cada cosa: con dos «Retiro» de personas distintas, es lo que las distingue.
        $duenios = User::query()->whereKey(array_unique([
            ...array_column($backup['carpetas'], 'user_id'),
            ...array_column($backup['playlists'], 'user_id'),
            ...array_column($backup['scripts'], 'user_id'),
        ]))->pluck('name', 'id');
        $de = fn (array $cosa) => $duenios[$cosa['user_id'] ?? 0] ?? null;

        return [
            'carpetas' => array_map(function (array $c) use ($carpetas, $de) {
                $actual = $carpetas[$c['id']] ?? null;

                return [
                    'id' => (int) $c['id'],
                    'nombre' => $c['nombre'],
                    'de' => $de($c),
                    'ahora' => $actual?->nombre,
                    'estado' => match (true) {
                        $actual === null => self::BORRADA,
                        $actual->nombre === $c['nombre'] && $this->mismosLugares($actual, $c) => self::IGUAL,
                        default => self::CAMBIO,
                    },
                ];
            }, $backup['carpetas']),

            'playlists' => array_map(function (array $p) use ($playlists, $nombreDeCarpeta, $de) {
                $actual = $playlists[$p['id']] ?? null;
                $pausas = count(array_filter($p['items'], fn (array $i) => $i['pista_id'] === null));

                return [
                    'id' => (int) $p['id'],
                    'nombre' => $p['nombre'],
                    'de' => $de($p),
                    'ahora' => $actual?->nombre,
                    'grupo' => (bool) $p['es_grupo'],
                    'carpeta' => isset($nombreDeCarpeta[$p['carpeta_id'] ?? 0]) ? (int) $p['carpeta_id'] : null,
                    'temas' => count($p['items']) - $pausas,
                    'pausas' => $pausas,
                    'estado' => match (true) {
                        $actual === null => self::BORRADA,
                        $this->playlistIgual($actual, $p) => self::IGUAL,
                        default => self::CAMBIO,
                    },
                ];
            }, $backup['playlists']),

            'scripts' => array_map(function (array $s) use ($scripts, $de) {
                $actual = $scripts[$s['id']] ?? null;

                return [
                    'id' => (int) $s['id'],
                    'nombre' => $s['nombre'],
                    'de' => $de($s),
                    'ahora' => $actual?->nombre,
                    'estado' => match (true) {
                        $actual === null => self::BORRADA,
                        $actual->nombre === $s['nombre']
                            && $actual->notas_inicio === ($s['notas_inicio'] ?? null)
                            && $actual->notas_fin === ($s['notas_fin'] ?? null)
                            && ArmarArchivo::bloquesDeScript($actual) == $s['bloques']
                            && $this->mismosLugares($actual, $s) => self::IGUAL,
                        default => self::CAMBIO,
                    },
                ];
            }, $backup['scripts']),
        ];
    }

    /**
     * @param  array<string, mixed>  $backup  lo que devolvió Backups::leer()
     * @param  array{carpetas?: array<int, int>, playlists?: array<int, int>, scripts?: array<int, int>}  $elegidos
     * @return array{carpetas: int, playlists: int, scripts: int, faltan: int, antes: string}
     */
    public function __invoke(User $quien, string $archivo, array $backup, array $elegidos): array
    {
        // Antes que nada, cómo está todo ahora: si algo sale mal, se vuelve con este.
        $antes = $this->backups->hacer(Backups::ANTES_DE_RESTAURAR);
        $fecha = self::fecha($backup);

        $cuenta = DB::transaction(function () use ($quien, $backup, $elegidos, $fecha) {
            $cuenta = ['carpetas' => 0, 'playlists' => 0, 'scripts' => 0, 'faltan' => 0];
            $elegido = fn (string $tipo, array $cosa) => in_array((int) $cosa['id'], $elegidos[$tipo] ?? [], true);

            foreach (array_filter($backup['carpetas'], fn (array $c) => $elegido('carpetas', $c)) as $c) {
                $this->carpeta($quien, $c, $fecha);
                $cuenta['carpetas']++;
            }

            foreach (array_filter($backup['playlists'], fn (array $p) => $elegido('playlists', $p)) as $p) {
                $cuenta['faltan'] += $this->playlist($quien, $p, $fecha);
                $cuenta['playlists']++;
            }

            foreach (array_filter($backup['scripts'], fn (array $s) => $elegido('scripts', $s)) as $s) {
                $this->script($quien, $s, $fecha);
                $cuenta['scripts']++;
            }

            return $cuenta;
        });

        Actividad::registrarBackup($quien, $archivo, "Restauró el backup del {$fecha}");

        return [...$cuenta, 'antes' => $antes];
    }

    /**
     * «13/12/2026», en hora de Argentina.
     *
     * @param  array<string, mixed>  $backup
     */
    public static function fecha(array $backup): string
    {
        return CarbonImmutable::parse((string) $backup['creado'])->setTimezone(Visita::ZONA)->format('d/m/Y');
    }

    /** @param  array<string, mixed>  $c */
    private function carpeta(User $quien, array $c, string $fecha): void
    {
        $carpeta = Carpeta::query()->find((int) $c['id']);
        $volvio = $carpeta === null;

        if ($carpeta === null) {
            $carpeta = new Carpeta;
            $carpeta->forceFill(['id' => (int) $c['id'], 'user_id' => $this->duenio($c, $quien)]);
        }

        $carpeta->forceFill(['nombre' => mb_substr($c['nombre'], 0, 100)])->save();
        $carpeta->lugares()->sync($this->lugaresQueExisten($c));

        Actividad::registrar($quien, $carpeta, $volvio ? "Volvió a crearla desde el backup del {$fecha}" : "La restauró desde el backup del {$fecha}");
    }

    /**
     * Devuelve cuántos temas no pudieron volver (se borraron del catálogo).
     *
     * @param  array<string, mixed>  $p
     */
    private function playlist(User $quien, array $p, string $fecha): int
    {
        $carpeta = $p['carpeta_id'] !== null && Carpeta::query()->whereKey($p['carpeta_id'])->exists() ? (int) $p['carpeta_id'] : null;
        $estado = [
            'nombre' => mb_substr($p['nombre'], 0, 100),
            'descripcion' => $p['descripcion'] ?? null,
            'items' => $p['items'],
            'bloques' => $p['bloques'],
            'desmarcados' => $p['desmarcados'] ?? [],
        ];

        $existen = $this->existentes(Pista::class, array_column($p['items'], 'pista_id'));
        $faltan = count(array_filter($p['items'], fn (array $i) => $i['pista_id'] !== null && ! isset($existen[(int) $i['pista_id']])));

        $playlist = Playlist::query()->find((int) $p['id']);

        if ($playlist === null) {
            $playlist = new Playlist;
            $playlist->forceFill([
                'id' => (int) $p['id'],
                'user_id' => $this->duenio($p, $quien),
                'carpeta_id' => $carpeta,
                'nombre' => $estado['nombre'],
                'descripcion' => $estado['descripcion'],
                'es_grupo' => (bool) $p['es_grupo'],
            ])->save();

            $playlist->volverA($estado);
            $playlist->podarBloques();
            $this->lugaresDePlaylist($playlist, $p, $carpeta);

            Actividad::registrar($quien, $playlist, "Volvió a crearla desde el backup del {$fecha}");

            return $faltan;
        }

        // Por su historial: queda en «Deshacer» como un cambio más.
        $ultimo = $playlist->cambios()->max('id');
        $playlist->cambiar($quien, "Restauró el backup del {$fecha}", fn () => $playlist->volverA($estado));

        $playlist->forceFill(['es_grupo' => (bool) $p['es_grupo'], 'carpeta_id' => $carpeta]);
        $otraCosa = $playlist->isDirty();
        $playlist->save();
        $otraCosa = $this->lugaresDePlaylist($playlist, $p, $carpeta) || $otraCosa;

        // Si sólo cambió algo que no va al historial (su carpeta, sus lugares), igual queda anotado.
        if ($otraCosa && $playlist->cambios()->max('id') === $ultimo) {
            Actividad::registrar($quien, $playlist, "La restauró desde el backup del {$fecha}");
        }

        return $faltan;
    }

    /**
     * Suelta, en sus lugares; en una carpeta, sin lugares propios (se ve donde
     * se ve la carpeta). Devuelve si cambió algo.
     *
     * @param  array<string, mixed>  $p
     */
    private function lugaresDePlaylist(Playlist $playlist, array $p, ?int $carpeta): bool
    {
        $cambios = $playlist->lugares()->sync($carpeta === null ? $this->lugaresQueExisten($p) : []);

        return $cambios['attached'] !== [] || $cambios['detached'] !== [];
    }

    /** @param  array<string, mixed>  $s */
    private function script(User $quien, array $s, string $fecha): void
    {
        $script = Script::query()->find((int) $s['id']);
        $volvio = $script === null;

        if ($script === null) {
            $script = new Script;
            $script->forceFill(['id' => (int) $s['id'], 'user_id' => $this->duenio($s, $quien)]);
        }

        $script->forceFill([
            'nombre' => mb_substr($s['nombre'], 0, 150),
            'notas_inicio' => $s['notas_inicio'] ?? null,
            'notas_fin' => $s['notas_fin'] ?? null,
        ])->save();

        $script->bloques()->delete();

        $pistas = [];
        $playlists = [];
        foreach ($s['bloques'] as $b) {
            $playlists[] = $b['playlist_id'] ?? null;
            foreach ($b['lineas'] as $l) {
                $pistas[] = $l['pista_id'] ?? null;
            }
        }
        Importar::llenarScript($script, $s['bloques'], $this->existentes(Pista::class, $pistas), $this->existentes(Playlist::class, $playlists));
        $script->lugares()->sync($this->lugaresQueExisten($s));
        $script->touch();

        Actividad::registrar($quien, $script, $volvio ? "Volvió a crearlo desde el backup del {$fecha}" : "Lo restauró desde el backup del {$fecha}");
    }

    /**
     * De estos ids, los que siguen existiendo (id => id).
     *
     * @param  class-string<Pista|Playlist>  $modelo
     * @param  array<int, mixed>  $ids
     * @return array<int, int>
     */
    private function existentes(string $modelo, array $ids): array
    {
        $existen = $modelo::query()->whereKey(array_values(array_unique(array_map('intval', array_filter($ids)))))->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_combine($existen, $existen);
    }

    /**
     * Su dueño de entonces, si sigue estando; si no, quien restaura.
     *
     * @param  array<string, mixed>  $cosa
     */
    private function duenio(array $cosa, User $quien): int
    {
        $id = (int) ($cosa['user_id'] ?? 0);

        return User::query()->whereKey($id)->exists() ? $id : $quien->id;
    }

    /**
     * @param  array<string, mixed>  $cosa
     * @return list<int>
     */
    private function lugaresQueExisten(array $cosa): array
    {
        return array_values(Lugar::query()->whereKey(array_map('intval', $cosa['lugares'] ?? []))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** @param  array<string, mixed>  $cosa */
    private function mismosLugares(Model $actual, array $cosa): bool
    {
        $ahora = $actual->getRelation('lugares')->modelKeys();
        $antes = array_map('intval', $cosa['lugares'] ?? []);
        sort($ahora);
        sort($antes);

        return $ahora === $antes;
    }

    /** @param  array<string, mixed>  $p */
    private function playlistIgual(Playlist $actual, array $p): bool
    {
        $estado = $actual->estado();

        return $estado['nombre'] === $p['nombre']
            && $estado['descripcion'] === ($p['descripcion'] ?? null)
            && $estado['items'] == $p['items']
            && $estado['bloques'] == $p['bloques']
            && $actual->es_grupo === (bool) $p['es_grupo']
            && $actual->carpeta_id === ($p['carpeta_id'] ?? null)
            && $this->mismosLugares($actual, $p);
    }
}
