<?php

namespace App\Catalogo;

use App\Models\Pista;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Los intérpretes de la biblioteca.
 *
 * El intérprete de una canción es el suyo o, si no tiene, el del álbum. Así un
 * compilado («Varios intérpretes») aporta a cada intérprete de sus temas, y
 * nadie aparece como «Varios intérpretes».
 *
 * Cada persona ve sólo los de los álbumes habilitados en sus lugares.
 *
 * Agrupar y comparar se deja a MySQL: con la intercalación utf8mb4_unicode_ci
 * «Mercedes Sosa», «mercedes sosa» y «Mercédes Sosa» son el mismo intérprete.
 */
class Interpretes
{
    public const EXPRESION = 'coalesce(pistas.interprete, albums.interprete)';

    /** @return Builder<Pista> */
    private static function pistas(User $usuario): Builder
    {
        return Pista::query()
            ->escuchablesPara($usuario)
            ->join('albums', 'albums.id', '=', 'pistas.album_id')
            ->whereRaw(self::EXPRESION.' is not null')
            ->whereRaw(self::EXPRESION.' <> ?', [AgregarPista::VARIOS_INTERPRETES]);
    }

    /**
     * @return Collection<int, array{nombre: string, albumes: int, canciones: int}>
     */
    public static function todos(User $usuario, ?string $buscar = null, ?int $limite = null): Collection
    {
        $consulta = self::pistas($usuario)
            ->selectRaw(self::EXPRESION.' as nombre, count(*) as canciones, count(distinct pistas.album_id) as albumes')
            ->groupByRaw(self::EXPRESION)
            ->orderBy('nombre');

        if ($buscar !== null) {
            $consulta->whereRaw(self::EXPRESION." like ? escape '!'", ['%'.Buscar::escapar($buscar).'%']);
        }

        if ($limite !== null) {
            $consulta->limit($limite);
        }

        return $consulta->toBase()->get()->map(fn (object $fila) => [
            'nombre' => (string) $fila->nombre,
            'albumes' => (int) $fila->albumes,
            'canciones' => (int) $fila->canciones,
        ]);
    }

    /**
     * Los ids de los álbumes donde suena alguien.
     *
     * @return Collection<int, int>
     */
    public static function albumesDe(User $usuario, string $nombre): Collection
    {
        return self::pistas($usuario)
            ->whereRaw(self::EXPRESION.' = ?', [$nombre])
            ->distinct()
            ->pluck('pistas.album_id')
            ->map(fn ($id) => (int) $id);
    }
}
