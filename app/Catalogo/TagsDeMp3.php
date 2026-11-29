<?php

namespace App\Catalogo;

/**
 * Lo que se sacó de un MP3, ya limpio.
 */
final class TagsDeMp3
{
    /**
     * @param  array<string, array<string, string>>  $crudos  Todos los tags por formato (id3v2, id3v1) más los datos técnicos del audio.
     */
    public function __construct(
        public readonly ?string $titulo,
        public readonly ?string $interprete,
        public readonly ?string $interpreteAlbum,
        public readonly ?string $album,
        public readonly ?string $compositor,
        public readonly ?string $genero,
        public readonly ?int $anio,
        public readonly ?int $numero,
        public readonly ?int $disco,
        public readonly ?int $duracionSeg,
        public readonly ?int $bitrateKbps,
        public readonly ?string $portada,
        public readonly array $crudos,
    ) {}
}
