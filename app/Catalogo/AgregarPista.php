<?php

namespace App\Catalogo;

use App\Models\Album;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Suma un MP3 subido por un admin a la biblioteca.
 *
 * Los MP3 de un CD llegan de a uno —una request por archivo, para no chocar con
 * el límite de subida del hosting—, así que cada uno tiene que encontrar su
 * álbum solo, por los tags.
 */
class AgregarPista
{
    public const VARIOS_INTERPRETES = 'Varios intérpretes';

    public function __construct(
        private readonly LeerTags $leerTags,
        private readonly NormalizarImagen $normalizarImagen,
    ) {}

    /**
     * @param  string|null  $lote  Identifica la tanda de subida (un CD arrastrado de una vez).
     * @return array{estado: 'agregada'|'repetida', album: Album, pista: Pista}
     *
     * @throws ValidationException si el archivo no es un MP3.
     */
    public function __invoke(UploadedFile $archivo, User $admin, ?string $lote = null): array
    {
        $ruta = (string) $archivo->getRealPath();
        $tags = ($this->leerTags)($ruta);

        if ($tags === null) {
            throw ValidationException::withMessages([
                'archivo' => 'No parece un MP3: no se encontró audio adentro.',
            ]);
        }

        $hash = (string) sha1_file($ruta);
        $album = $this->albumPara($tags, $admin, $lote);

        if ($album->wasRecentlyCreated) {
            $album->habilitarEnLosCentros();
        }

        $repetida = $album->pistas()->where('hash', $hash)->first();

        if ($repetida) {
            return ['estado' => 'repetida', 'album' => $album, 'pista' => $repetida];
        }

        $guardado = $archivo->storeAs("audio/{$album->id}", Str::ulid().'.mp3', 'local');

        if ($guardado === false) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo en el servidor.']);
        }

        try {
            $pista = DB::transaction(function () use ($album, $tags, $archivo, $guardado, $hash) {
                $pista = $album->pistas()->create([
                    'titulo' => $tags->titulo ?? $this->tituloDesdeElNombre($archivo->getClientOriginalName()),
                    'interprete' => $tags->interprete,
                    'compositor' => $tags->compositor,
                    'numero' => $tags->numero,
                    'disco' => $tags->disco,
                    'anio' => $tags->anio,
                    'genero' => $tags->genero,
                    'duracion_seg' => $tags->duracionSeg,
                    'bitrate' => $tags->bitrateKbps,
                    'tamanio' => (int) $archivo->getSize(),
                    'archivo' => $guardado,
                    'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                    'hash' => $hash,
                    'tags' => $tags->crudos,
                    'tags_leidos_en' => now(),
                    // Subida a mano: está sólo acá, no hay copia en la nube.
                    'en_server' => true,
                    'en_nube' => false,
                ]);

                $this->completarElAlbum($album, $tags);

                return $pista;
            });
        } catch (Throwable $e) {
            // Sin fila en la base, el archivo sería basura que nadie ve ni borra.
            Storage::disk('local')->delete($guardado);

            throw $e;
        }

        return ['estado' => 'agregada', 'album' => $album->refresh(), 'pista' => $pista];
    }

    private function albumPara(TagsDeMp3 $tags, User $admin, ?string $lote): Album
    {
        // Sin tag de álbum: todo lo de esta tanda va junto, y un admin lo revisa.
        if ($tags->album === null) {
            return Album::query()->createOrFirst(
                ['clave' => 'lote:'.($lote ?? Str::uuid())],
                ['titulo' => 'Sin título', 'revisar' => true, 'subido_por' => $admin->id, 'lote' => $lote],
            );
        }

        /*
         * Un compilado: cada tema con su intérprete y sin «artista del álbum».
         * Dentro de la misma tanda, el mismo título de álbum es el mismo CD.
         */
        if ($tags->interpreteAlbum === null && $lote !== null) {
            $delLote = Album::query()
                ->where('lote', $lote)
                ->get()
                ->first(fn (Album $a) => Str::of($a->titulo)->squish()->lower()->toString()
                    === Str::of($tags->album)->squish()->lower()->toString());

            if ($delLote) {
                if ($delLote->interprete !== null
                    && Str::lower($delLote->interprete) !== Str::lower((string) $tags->interprete)) {
                    $delLote->update(['interprete' => self::VARIOS_INTERPRETES]);
                }

                return $delLote;
            }
        }

        $interprete = $tags->interpreteAlbum ?? $tags->interprete;

        return Album::query()->createOrFirst(
            ['clave' => Album::claveDe($tags->album, $interprete)],
            [
                'titulo' => $tags->album,
                'interprete' => $interprete,
                'subido_por' => $admin->id,
                'lote' => $lote,
            ],
        );
    }

    /**
     * Lo que el álbum todavía no sabe y esta pista sí: año, género, carátula.
     * Nunca pisa lo que ya tiene, y menos una carátula que eligió un admin.
     */
    private function completarElAlbum(Album $album, TagsDeMp3 $tags): void
    {
        $album->anio ??= $tags->anio;
        $album->genero ??= $tags->genero;

        if ($tags->titulo === null) {
            $album->revisar = true;
        }

        if ($album->portada === null && $tags->portada !== null) {
            $jpg = ($this->normalizarImagen)($tags->portada);

            if ($jpg !== null) {
                $ruta = "portadas/album-{$album->id}.jpg";
                Storage::disk('local')->put($ruta, $jpg);
                $album->portada = $ruta;
                $album->portada_origen = Album::PORTADA_EMBEBIDA;
            }
        }

        $album->save();
    }

    /** "03 - Zamba de mi esperanza.mp3" → "Zamba de mi esperanza". */
    private function tituloDesdeElNombre(string $nombre): string
    {
        $sinExtension = pathinfo($nombre, PATHINFO_FILENAME);
        $sinNumero = preg_replace('/^\s*\d{1,3}\s*[-._)]\s*/', '', $sinExtension) ?? $sinExtension;
        $limpio = trim(str_replace('_', ' ', $sinNumero));

        return mb_substr($limpio !== '' ? $limpio : $sinExtension, 0, 255);
    }
}
