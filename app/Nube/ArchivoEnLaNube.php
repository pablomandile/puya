<?php

namespace App\Nube;

/**
 * Un archivo o una carpeta de una fuente. `ruta` es relativa a la raíz de la
 * fuente y usa siempre "/", venga de Windows o de rclone.
 */
final class ArchivoEnLaNube
{
    public function __construct(
        public readonly string $ruta,
        public readonly string $nombre,
        public readonly int $bytes,
        public readonly bool $esCarpeta = false,
    ) {}

    public function extension(): string
    {
        return mb_strtolower(pathinfo($this->nombre, PATHINFO_EXTENSION));
    }
}
