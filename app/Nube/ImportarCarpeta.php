<?php

namespace App\Nube;

use App\Catalogo\NormalizarImagen;
use App\Models\Album;
use App\Models\Fuente;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Suma a la biblioteca la carpeta de un CD que está en la nube, sin bajar los MP3.
 *
 * Es el primer paso y es rápido: lista la carpeta y deja una pista por MP3, con
 * el título sacado del nombre del archivo. Los tags se leen después, de a
 * pocos (LeerTagsDeLaNube), para que ninguna request dure lo suficiente como
 * para que el hosting la corte.
 *
 * Volver a importar la misma carpeta suma sólo los MP3 nuevos.
 */
class ImportarCarpeta
{
    private const IMAGENES = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly NormalizarImagen $normalizarImagen) {}

    /**
     * @return array{album: Album, nuevas: int, pendientes: list<int>}
     */
    public function __invoke(Fuente $fuente, string $carpeta, User $admin): array
    {
        $carpeta = trim($carpeta, '/');
        $lector = $fuente->lector();

        try {
            $archivos = $lector->archivos($fuente->ruta, $carpeta);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['carpeta' => 'No se pudo leer la carpeta: '.$e->getMessage()]);
        }

        $mp3 = array_values(array_filter($archivos, fn (ArchivoEnLaNube $a) => $a->extension() === 'mp3'));
        usort($mp3, fn ($a, $b) => strnatcasecmp($a->ruta, $b->ruta));

        if ($mp3 === []) {
            throw ValidationException::withMessages(['carpeta' => 'En esa carpeta no hay archivos MP3.']);
        }

        $album = Album::query()->createOrFirst(
            ['clave' => 'nube:'.$fuente->id.':'.sha1($carpeta)],
            [
                'fuente_id' => $fuente->id,
                'ruta_en_nube' => $carpeta,
                // Provisorio: cuando se lean los tags, sale el título de verdad.
                'titulo' => $this->nombreDeCarpeta($carpeta, $fuente),
                'subido_por' => $admin->id,
            ],
        );

        if ($album->wasRecentlyCreated) {
            $album->habilitarEnLosCentros();
        }

        $yaEstan = $album->pistas()->pluck('ruta_en_nube')->all();
        $nuevas = 0;

        foreach ($mp3 as $archivo) {
            if (in_array($archivo->ruta, $yaEstan, true)) {
                continue;
            }

            $album->pistas()->create([
                'titulo' => $this->tituloDesdeElNombre($archivo->nombre),
                'numero' => $this->numeroDesdeElNombre($archivo->nombre),
                'tamanio' => $archivo->bytes,
                // Adónde va a ir cuando se traiga. Todavía no existe.
                'archivo' => "audio/{$album->id}/".Str::ulid().'.mp3',
                'nombre_original' => mb_substr($archivo->nombre, 0, 255),
                'hash' => sha1('nube:'.$fuente->id.':'.$archivo->ruta),
                'en_server' => false,
                'en_nube' => true,
                'ruta_en_nube' => $archivo->ruta,
            ]);
            $nuevas++;
        }

        if ($album->portada === null) {
            $this->portadaDeLaCarpeta($album, $fuente, $archivos);
        }

        return [
            'album' => $album->refresh(),
            'nuevas' => $nuevas,
            'pendientes' => array_values($album->pistas()->whereNull('tags_leidos_en')->pluck('id')->map(fn ($id) => (int) $id)->all()),
        ];
    }

    /**
     * Una imagen suelta en la carpeta del CD: cover.jpg, folder.jpg, la tapa
     * escaneada. Si no hay, la carátula sale después de los tags.
     *
     * @param  list<ArchivoEnLaNube>  $archivos
     */
    private function portadaDeLaCarpeta(Album $album, Fuente $fuente, array $archivos): void
    {
        $imagenes = array_values(array_filter(
            $archivos,
            fn (ArchivoEnLaNube $a) => in_array($a->extension(), self::IMAGENES, true) && $a->bytes < 15_000_000,
        ));

        if ($imagenes === []) {
            return;
        }

        // Primero las que se llaman como una tapa; entre las demás, la más pesada.
        usort($imagenes, function (ArchivoEnLaNube $a, ArchivoEnLaNube $b) {
            $esTapa = fn (ArchivoEnLaNube $x) => (int) preg_match('/(cover|folder|front|tapa|portada|frente)/i', $x->nombre);

            return [$esTapa($b), $b->bytes] <=> [$esTapa($a), $a->bytes];
        });

        $temporal = tempnam(sys_get_temp_dir(), 'puya-tapa');

        try {
            if (! $fuente->lector()->traer($fuente->ruta, $imagenes[0]->ruta, $temporal)) {
                return;
            }

            $jpg = ($this->normalizarImagen)((string) file_get_contents($temporal));

            if ($jpg !== null) {
                $ruta = "portadas/album-{$album->id}.jpg";
                Storage::disk('local')->put($ruta, $jpg);
                $album->forceFill(['portada' => $ruta, 'portada_origen' => Album::PORTADA_CARPETA])->save();
            }
        } finally {
            @unlink($temporal);
        }
    }

    private function nombreDeCarpeta(string $carpeta, Fuente $fuente): string
    {
        $nombre = $carpeta === '' ? $fuente->nombre : basename($carpeta);

        return mb_substr($nombre, 0, 255);
    }

    /** "03 - Zamba de mi esperanza.mp3" → "Zamba de mi esperanza". */
    private function tituloDesdeElNombre(string $nombre): string
    {
        $sinExtension = pathinfo($nombre, PATHINFO_FILENAME);
        $sinNumero = preg_replace('/^\s*\d{1,3}\s*[-._)]\s*/', '', $sinExtension) ?? $sinExtension;
        $limpio = trim(str_replace('_', ' ', $sinNumero));

        return mb_substr($limpio !== '' ? $limpio : $sinExtension, 0, 255);
    }

    private function numeroDesdeElNombre(string $nombre): ?int
    {
        return preg_match('/^\s*(\d{1,3})\s*[-._) ]/', $nombre, $m) && (int) $m[1] > 0 ? (int) $m[1] : null;
    }
}
