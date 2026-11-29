<?php

namespace App\Nube;

use App\Catalogo\AgregarPista;
use App\Catalogo\LeerTags;
use App\Catalogo\NormalizarImagen;
use App\Catalogo\TagsDeMp3;
use App\Models\Album;
use App\Models\Pista;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lee los tags de unas pocas pistas de la nube, sin bajarlas: sólo el principio
 * de cada archivo, de a tres en paralelo.
 *
 * La pantalla lo llama de a tandas chicas hasta que no queda ninguna sin leer.
 * Así cada request dura unos segundos (en OneDrive cada lectura es ~8 s de
 * espera de red) y si algo se corta, se retoma donde quedó.
 */
class LeerTagsDeLaNube
{
    public const MAXIMO_POR_TANDA = 6;

    public function __construct(
        private readonly LeerTags $leerTags,
        private readonly NormalizarImagen $normalizarImagen,
    ) {}

    /**
     * @param  Collection<int, Pista>  $pistas  Todas del mismo álbum.
     * @return array{leidas: list<int>, fallidas: list<int>}
     */
    public function __invoke(Album $album, Collection $pistas): array
    {
        $fuente = $album->fuente;
        $porRuta = $pistas->filter(fn (Pista $p) => $p->ruta_en_nube !== null)->keyBy('ruta_en_nube');
        $rutas = array_values(array_map(fn (Pista $p) => (string) $p->ruta_en_nube, $porRuta->all()));
        $leidas = [];
        $fallidas = [];

        $fuente?->lector()->cabeceras(
            $fuente->ruta,
            $rutas,
            function (string $ruta, ?string $cabecera) use ($porRuta, $album, &$leidas, &$fallidas) {
                /** @var Pista $pista */
                $pista = $porRuta[$ruta];

                if ($cabecera === null) {
                    // Falló la lectura (la red, un timeout): queda sin leer para reintentar.
                    $fallidas[] = $pista->id;

                    return;
                }

                $tags = $this->leer($cabecera, $pista->tamanio);
                $this->aplicar($pista, $album, $tags);
                $leidas[] = $pista->id;
            },
            (int) config('puya.bytes_cabecera'),
        );

        $this->completarElAlbum($album->refresh());

        return ['leidas' => $leidas, 'fallidas' => $fallidas];
    }

    private function leer(string $cabecera, int $tamanioReal): ?TagsDeMp3
    {
        $temporal = tempnam(sys_get_temp_dir(), 'puya-cab');

        try {
            file_put_contents($temporal, $cabecera);

            return ($this->leerTags)($temporal, $tamanioReal > 0 ? $tamanioReal : null, exigirAudio: false);
        } finally {
            @unlink($temporal);
        }
    }

    private function aplicar(Pista $pista, Album $album, ?TagsDeMp3 $tags): void
    {
        if ($tags === null) {
            // Sin tags que leer: queda con el nombre del archivo y el álbum, para revisar.
            $pista->tags_leidos_en = now();
            $pista->save();
            $album->forceFill(['revisar' => true])->save();

            return;
        }

        // Lo que un admin ya corrigió a mano no se pisa.
        if ($pista->tags_editados_en === null) {
            $pista->fill(array_filter([
                'titulo' => $tags->titulo,
                'interprete' => $tags->interprete,
                'compositor' => $tags->compositor,
                'numero' => $tags->numero,
                'disco' => $tags->disco,
                'anio' => $tags->anio,
                'genero' => $tags->genero,
            ], fn ($v) => $v !== null));
        }

        $pista->duracion_seg = $tags->duracionSeg ?? $pista->duracion_seg;
        $pista->bitrate = $tags->bitrateKbps ?? $pista->bitrate;
        $pista->tags = $tags->crudos + [
            // Datos para armar el álbum al final; no se muestran.
            '_album' => array_filter([
                'album' => $tags->album,
                'band' => $tags->interpreteAlbum,
            ]),
        ];
        $pista->tags_leidos_en = now();
        $pista->save();

        if ($tags->titulo === null) {
            $album->forceFill(['revisar' => true])->save();
        }

        if ($album->portada === null && $tags->portada !== null) {
            $jpg = ($this->normalizarImagen)($tags->portada);

            if ($jpg !== null) {
                $ruta = "portadas/album-{$album->id}.jpg";
                Storage::disk('local')->put($ruta, $jpg);
                $album->forceFill(['portada' => $ruta, 'portada_origen' => Album::PORTADA_EMBEBIDA])->save();
            }
        }
    }

    /**
     * Título, intérprete, año y género del álbum, por mayoría entre sus pistas.
     * Sólo lo que sigue como lo dejó la importación: lo que un admin cambió, queda.
     */
    private function completarElAlbum(Album $album): void
    {
        $pistas = $album->pistas()->whereNotNull('tags_leidos_en')->get();

        if ($pistas->isEmpty()) {
            return;
        }

        /*
         * countBy() usa los valores como claves, y PHP convierte en entero una
         * clave numérica: un álbum llamado «1999» volvería como int. Por eso
         * la clave se pasa de nuevo a texto.
         */
        $masComun = fn (Collection $valores): ?string => $valores
            ->filter(fn ($v) => is_string($v) && $v !== '')
            ->countBy()
            ->sortDesc()
            ->keys()
            ->map(fn (int|string $clave) => (string) $clave)
            ->first();

        $tituloDeCarpeta = mb_substr(basename((string) $album->ruta_en_nube), 0, 255);

        if ($album->titulo === $tituloDeCarpeta || $album->titulo === '') {
            $album->titulo = $masComun($pistas->map(fn (Pista $p) => $p->tags['_album']['album'] ?? null)) ?? $album->titulo;
        }

        if ($album->interprete === null) {
            $deAlbum = $masComun($pistas->map(fn (Pista $p) => $p->tags['_album']['band'] ?? null));
            $deCadaUno = $pistas->pluck('interprete')->filter()->map(fn ($i) => Str::lower($i))->unique();

            $album->interprete = $deAlbum
                ?? ($deCadaUno->count() > 1 ? AgregarPista::VARIOS_INTERPRETES : $pistas->pluck('interprete')->filter()->first());
        }

        $album->anio ??= $pistas->pluck('anio')->filter()->countBy()->sortDesc()->keys()
            ->map(fn (int|string $anio) => (int) $anio)
            ->first();
        $album->genero ??= $masComun($pistas->pluck('genero'));
        $album->save();
    }
}
