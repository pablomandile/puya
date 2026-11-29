<?php

namespace App\Catalogo;

use getID3;
use getid3_lib;

/**
 * Lee un MP3 con getID3 y devuelve sus tags, o null si no es un MP3.
 *
 * Sirve para el archivo entero (una subida) y para el encabezado de uno que
 * está en la nube. En ese caso:
 *  - hay que pasarle el tamaño real: si no, getID3 calcula la duración sobre
 *    el pedazo leído (medido en dharmify: daba 46 s en vez de 1:03:47);
 *  - `$exigirAudio = false`: con una carátula grande, el encabezado puede
 *    terminar antes del primer frame de audio, y los tags igual sirven.
 */
class LeerTags
{
    public function __invoke(string $ruta, ?int $tamanioReal = null, bool $exigirAudio = true): ?TagsDeMp3
    {
        $getId3 = new getID3;
        $getId3->setOption(['encoding' => 'UTF-8']);

        $info = $getId3->analyze($ruta, $tamanioReal);
        getid3_lib::CopyTagsToComments($info);

        /*
         * La extensión no alcanza: un .mp3 puede ser cualquier cosa. Que getID3
         * haya encontrado frames de audio MPEG es lo que dice que suena.
         */
        $esMp3 = ($info['fileformat'] ?? null) === 'mp3' && ($info['audio']['dataformat'] ?? null) === 'mp3';
        $tieneTags = ! empty($info['tags']);

        if ($exigirAudio ? ! $esMp3 : ! ($esMp3 || $tieneTags)) {
            return null;
        }

        $comentarios = $info['comments'] ?? [];

        $texto = function (string $clave) use ($comentarios): ?string {
            $valor = $comentarios[$clave][0] ?? null;

            if (! is_scalar($valor)) {
                return null;
            }

            $limpio = trim(mb_scrub((string) $valor, 'UTF-8'));

            return $limpio === '' ? null : mb_substr($limpio, 0, 255);
        };

        $segundos = $info['playtime_seconds'] ?? null;
        $bitrate = $info['audio']['bitrate'] ?? null;
        $portada = $comentarios['picture'][0]['data'] ?? null;

        return new TagsDeMp3(
            titulo: $texto('title'),
            interprete: $texto('artist'),
            // TPE2, el «artista del álbum»: lo que agrupa un compilado.
            interpreteAlbum: $texto('band'),
            album: $texto('album'),
            compositor: $texto('composer'),
            genero: $texto('genre'),
            anio: $this->anio($texto('year') ?? $texto('recording_time') ?? $texto('date')),
            numero: $this->primerNumero($texto('track_number')),
            disco: $this->primerNumero($texto('part_of_a_set')),
            duracionSeg: is_numeric($segundos) ? (int) round((float) $segundos) : null,
            bitrateKbps: is_numeric($bitrate) ? (int) round((float) $bitrate / 1000) : null,
            portada: is_string($portada) && $portada !== '' ? $portada : null,
            crudos: $this->crudos($info),
        );
    }

    /** "3/12" → 3. */
    private function primerNumero(?string $valor): ?int
    {
        if ($valor === null || ! preg_match('/\d+/', $valor, $m)) {
            return null;
        }

        $numero = (int) $m[0];

        return $numero > 0 && $numero < 65536 ? $numero : null;
    }

    /** "2019-05-01", "2019" o "(p) 2019" → 2019. */
    private function anio(?string $valor): ?int
    {
        if ($valor === null || ! preg_match('/\b(1[89]\d\d|2\d\d\d)\b/', $valor, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * Todos los tags tal como vinieron, para el panel «Información», más los
     * datos técnicos del audio. Sin la imagen: son bytes, no texto, y ya se
     * guarda aparte como carátula.
     *
     * @param  array<string, mixed>  $info
     * @return array<string, array<string, string>>
     */
    private function crudos(array $info): array
    {
        $crudos = [];

        foreach (($info['tags'] ?? []) as $formato => $tags) {
            foreach ((array) $tags as $nombre => $valores) {
                if ($nombre === 'picture') {
                    continue;
                }

                $textos = array_filter(
                    array_map(
                        fn ($v) => is_scalar($v) ? trim(mb_scrub((string) $v, 'UTF-8')) : '',
                        (array) $valores,
                    ),
                    fn (string $v) => $v !== '',
                );

                if ($textos) {
                    $crudos[(string) $formato][(string) $nombre] = mb_substr(implode(' / ', $textos), 0, 2000);
                }
            }
        }

        $audio = $info['audio'] ?? [];

        $crudos['audio'] = array_filter([
            'bitrate' => isset($audio['bitrate']) ? round((float) $audio['bitrate'] / 1000).' kbps' : null,
            'bitrate_mode' => isset($audio['bitrate_mode']) ? strtoupper((string) $audio['bitrate_mode']) : null,
            'sample_rate' => isset($audio['sample_rate']) ? $audio['sample_rate'].' Hz' : null,
            'channels' => isset($audio['channels']) ? (string) $audio['channels'] : null,
            'channelmode' => isset($audio['channelmode']) ? (string) $audio['channelmode'] : null,
            'encoder' => isset($audio['encoder']) ? trim((string) $audio['encoder']) : null,
        ], fn ($v) => $v !== null && $v !== '');

        return $crudos;
    }
}
