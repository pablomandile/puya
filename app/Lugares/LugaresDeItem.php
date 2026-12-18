<?php

namespace App\Lugares;

use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;

/**
 * Lo que la página de un álbum, una playlist, una carpeta o un script necesita sobre sus
 * lugares: dónde se ve (para la etiqueta «Solo vos y el superadmin» / «Se ve en…»)
 * y, para un admin, todo lo necesario para cambiarlo (el de un Centro, sólo
 * su Centro).
 */
class LugaresDeItem
{
    /**
     * @return array{seVeEn: list<string>, puedeHabilitar: bool, todos: list<array{id: int, nombre: string, tipo: string}>, elegidos: list<int>, faltantes: int}
     */
    public static function de(Album|Playlist|Script|Carpeta $item, User $usuario): array
    {
        /*
         * Una playlist que está en una carpeta se ve donde se ve la carpeta, y
         * se habilita desde la carpeta: acá sólo se muestra dónde.
         */
        $enCarpeta = $item instanceof Playlist && $item->carpeta_id !== null && $item->carpeta !== null;
        $deDonde = $enCarpeta ? $item->carpeta : $item;

        $lugares = $deDonde->lugares()
            ->orderByRaw('tipo = ? desc', [Lugar::TIPO_CENTRO])
            ->orderBy('nombre')
            ->get(['lugares.id', 'lugares.nombre']);

        $esAdmin = $usuario->esAdmin() && ! $enCarpeta;

        // El superadmin elige entre todos; el admin de un Centro, sólo su Centro.
        $todos = match (true) {
            ! $esAdmin => [],
            $usuario->esSuperadmin() => Lugar::paraElegir(),
            default => $usuario->lugarActual !== null ? [$usuario->lugarActual->paraLaVista()] : [],
        };

        return [
            'seVeEn' => array_values($lugares->pluck('nombre')->map(fn ($n) => (string) $n)->all()),
            'puedeHabilitar' => $esAdmin,
            'todos' => $todos,
            'elegidos' => $esAdmin ? array_values(array_map(intval(...), $lugares->modelKeys())) : [],
            'faltantes' => $esAdmin && ! $item instanceof Album
                ? app(Habilitar::class)->faltantes($item, $usuario->lugaresQueAdministra())
                : 0,
        ];
    }
}
