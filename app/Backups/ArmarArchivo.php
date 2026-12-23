<?php

namespace App\Backups;

use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\ScriptBloque;
use App\Models\ScriptLinea;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Arma el archivo JSON de una exportación o de un backup: carpetas, playlists
 * (los grupos son playlists con es_grupo) y scripts, más un diccionario de los
 * temas que usan, para encontrarlos al importar.
 *
 * Los ítems y bloques de cada playlist tienen la forma de Playlist::estado(),
 * así un backup vuelve con Playlist::volverA() tal cual. Una exportación no
 * lleva dueños, lugares ni quién desmarcó qué: lo importado es de quien lo
 * importa, y privado. Un backup sí, para dejar todo como estaba.
 */
class ArmarArchivo
{
    public const FORMATO = 'puya';

    public const VERSION = 1;

    public const EXPORTACION = 'exportacion';

    public const BACKUP = 'backup';

    /**
     * Lo de toda la app, para un backup.
     *
     * @return array<string, mixed>
     */
    public function todo(string $motivo): array
    {
        return $this->armar(
            self::BACKUP,
            Carpeta::query()->orderBy('id')->get(),
            Playlist::query()->orderBy('id')->get(),
            Script::query()->orderBy('id')->get(),
            ['motivo' => $motivo],
        );
    }

    /**
     * Lo de una persona: sus carpetas (con lo que tienen adentro), sus playlists y grupos, y sus scripts.
     *
     * @return array<string, mixed>
     */
    public function todoLoMio(User $usuario): array
    {
        $carpetas = Carpeta::query()->where('user_id', $usuario->id)->orderBy('id')->get();

        $playlists = Playlist::query()
            ->where(fn ($q) => $q->where('user_id', $usuario->id)->orWhereIn('carpeta_id', $carpetas->modelKeys()))
            ->orderBy('id')->get();

        return $this->armar(
            self::EXPORTACION,
            $carpetas,
            $playlists,
            Script::query()->where('user_id', $usuario->id)->orderBy('id')->get(),
        );
    }

    /**
     * Una sola cosa. Una carpeta va con sus playlists; una playlist suelta, sin su carpeta.
     *
     * @return array<string, mixed>
     */
    public function uno(Carpeta|Playlist|Script $cosa): array
    {
        return match (true) {
            $cosa instanceof Carpeta => $this->armar(self::EXPORTACION, new Collection([$cosa]), $cosa->playlistsEnOrden(), new Collection),
            $cosa instanceof Playlist => $this->armar(self::EXPORTACION, new Collection, new Collection([$cosa]), new Collection),
            default => $this->armar(self::EXPORTACION, new Collection, new Collection, new Collection([$cosa])),
        };
    }

    /**
     * @param  Collection<int, Carpeta>  $carpetas
     * @param  Collection<int, Playlist>  $playlists
     * @param  Collection<int, Script>  $scripts
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function armar(string $tipo, Collection $carpetas, Collection $playlists, Collection $scripts, array $extra = []): array
    {
        $backup = $tipo === self::BACKUP;
        $carpetaIds = array_flip($carpetas->modelKeys());

        if ($backup) {
            $carpetas->load('lugares:id');
            $playlists->load('lugares:id');
            $scripts->load('lugares:id');
        }

        $scripts->load('bloques.lineas');

        $filasDePlaylists = $playlists->map(function (Playlist $p) use ($backup, $carpetaIds) {
            $estado = $p->estado();

            return [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'descripcion' => $p->descripcion,
                'es_grupo' => $p->es_grupo,
                // Si su carpeta no viaja en el archivo, va suelta.
                'carpeta_id' => $p->carpeta_id !== null && isset($carpetaIds[$p->carpeta_id]) ? $p->carpeta_id : null,
                ...($backup ? ['user_id' => $p->user_id, 'lugares' => $this->lugares($p)] : []),
                'bloques' => $estado['bloques'],
                'items' => $estado['items'],
                ...($backup ? ['desmarcados' => $estado['desmarcados']] : []),
            ];
        })->values()->all();

        $filasDeScripts = $scripts->map(fn (Script $s) => [
            'id' => $s->id,
            'nombre' => $s->nombre,
            'notas_inicio' => $s->notas_inicio,
            'notas_fin' => $s->notas_fin,
            ...($backup ? ['user_id' => $s->user_id, 'lugares' => $this->lugares($s)] : []),
            'bloques' => self::bloquesDeScript($s),
        ])->values()->all();

        $grupos = count(array_filter($filasDePlaylists, fn (array $p) => $p['es_grupo']));

        return [
            'formato' => self::FORMATO,
            'version' => self::VERSION,
            'tipo' => $tipo,
            'creado' => now()->toIso8601ZuluString(),
            ...$extra,
            'resumen' => [
                'carpetas' => $carpetas->count(),
                'playlists' => count($filasDePlaylists) - $grupos,
                'grupos' => $grupos,
                'scripts' => count($filasDeScripts),
            ],
            'pistas' => $this->pistas($filasDePlaylists, $filasDeScripts),
            'carpetas' => $carpetas->map(fn (Carpeta $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                ...($backup ? ['user_id' => $c->user_id, 'lugares' => $this->lugares($c)] : []),
            ])->values()->all(),
            'playlists' => $filasDePlaylists,
            'scripts' => $filasDeScripts,
        ];
    }

    /**
     * Los bloques de un script, con sus líneas en orden, como van en el archivo.
     *
     * @return array<int, array{titulo: string, playlist_id: int|null, lineas: array<int, array<string, mixed>>}>
     */
    public static function bloquesDeScript(Script $script): array
    {
        return $script->bloques->map(fn (ScriptBloque $b) => [
            'titulo' => $b->titulo,
            'playlist_id' => $b->playlist_id,
            'lineas' => $b->lineas->map(fn (ScriptLinea $l) => [
                'pista_id' => $l->pista_id,
                'desde_seg' => $l->desde_seg,
                'hasta_seg' => $l->hasta_seg,
                'es_pausa' => $l->es_pausa,
                'titulo' => $l->titulo,
                'interprete' => $l->interprete,
                'album' => $l->album,
                'duracion_seg' => $l->duracion_seg,
                'comentario' => $l->comentario,
            ])->values()->all(),
        ])->values()->all();
    }

    /** @return list<int> */
    private function lugares(Carpeta|Playlist|Script $cosa): array
    {
        return array_values(array_map('intval', $cosa->lugares->modelKeys()));
    }

    /**
     * Los temas que se usan, por id: con el hash del archivo para encontrarlo
     * aunque haya cambiado de id, y el texto para avisar cuál falta.
     *
     * @param  array<int, array<string, mixed>>  $playlists
     * @param  array<int, array<string, mixed>>  $scripts
     * @return array<int, array{hash: string, titulo: string, interprete: string|null, album: string|null, duracion_seg: int|null}>
     */
    private function pistas(array $playlists, array $scripts): array
    {
        $ids = [];
        foreach ($playlists as $p) {
            foreach ($p['items'] as $i) {
                if ($i['pista_id'] !== null) {
                    $ids[$i['pista_id']] = true;
                }
            }
        }
        foreach ($scripts as $s) {
            foreach ($s['bloques'] as $b) {
                foreach ($b['lineas'] as $l) {
                    if ($l['pista_id'] !== null) {
                        $ids[$l['pista_id']] = true;
                    }
                }
            }
        }

        $pistas = [];
        foreach (Pista::query()->with('album:id,titulo,interprete')->whereKey(array_keys($ids))->orderBy('id')->get() as $pista) {
            $pistas[$pista->id] = [
                'hash' => $pista->hash,
                'titulo' => $pista->titulo,
                'interprete' => $pista->interprete ?? $pista->album?->interprete,
                'album' => $pista->album?->titulo,
                'duracion_seg' => $pista->duracion_seg,
            ];
        }

        return $pistas;
    }
}
