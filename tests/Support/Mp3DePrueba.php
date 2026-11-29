<?php

namespace Tests\Support;

use getID3;
use getid3_writetags;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Fabrica MP3 de verdad para los tests, sin binarios en el repo ni ffmpeg.
 *
 * El audio son frames MPEG-1 Layer III de silencio (128 kbps, 44,1 kHz: 417
 * bytes cada uno, unos 26 ms), y los tags se escriben con el mismo getID3 que
 * después los lee. ffprobe los reconoce como MP3 con la duración exacta.
 */
class Mp3DePrueba
{
    /**
     * @param  array<string, string>  $tags  Claves de getID3: title, artist, band, album, year, genre, track_number, part_of_a_set, composer.
     * @param  bool  $conPortada  Si lleva una carátula JPG embebida (APIC).
     * @param  int  $frames  Cuántos frames de audio: 200 son unos 5 segundos.
     */
    public static function crear(
        array $tags = [],
        bool $conPortada = false,
        int $frames = 200,
        string $nombre = 'pista.mp3',
    ): UploadedFile {
        $ruta = tempnam(sys_get_temp_dir(), 'puya').'.mp3';
        file_put_contents($ruta, str_repeat("\xFF\xFB\x90\xC4".str_repeat("\x00", 413), $frames));

        if ($tags !== [] || $conPortada) {
            self::escribirTags($ruta, $tags, $conPortada);
        }

        return new UploadedFile($ruta, $nombre, 'audio/mpeg', null, test: true);
    }

    /** Un archivo con extensión .mp3 que no es audio. */
    public static function falso(): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'puya').'.mp3';
        file_put_contents($ruta, str_repeat('esto no es un mp3 ', 500));

        return new UploadedFile($ruta, 'falso.mp3', 'audio/mpeg', null, test: true);
    }

    /**
     * @param  array<string, string>  $tags
     */
    private static function escribirTags(string $ruta, array $tags, bool $conPortada): void
    {
        // El writer de getID3 exige que la clase principal ya esté cargada.
        class_exists(getID3::class);
        require_once base_path('vendor/james-heinrich/getid3/getid3/write.php');

        $datos = array_map(fn (string $v) => [$v], $tags);

        if ($conPortada) {
            $imagen = imagecreatetruecolor(400, 400);
            imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 217, 85, 140));
            ob_start();
            imagejpeg($imagen, null, 90);
            $jpg = (string) ob_get_clean();

            $datos['attached_picture'] = [[
                'data' => $jpg,
                'picturetypeid' => 3,
                'description' => 'Tapa',
                'mime' => 'image/jpeg',
            ]];
        }

        $escritor = new getid3_writetags;
        $escritor->filename = $ruta;
        $escritor->tagformats = ['id3v2.3'];
        $escritor->tag_encoding = 'UTF-8';
        $escritor->overwrite_tags = true;
        $escritor->tag_data = $datos;

        if (! $escritor->WriteTags()) {
            throw new RuntimeException('No se pudieron escribir los tags: '.implode('; ', $escritor->errors));
        }
    }
}
