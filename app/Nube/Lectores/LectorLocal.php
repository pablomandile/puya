<?php

namespace App\Nube\Lectores;

use App\Nube\ArchivoEnLaNube;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Una carpeta del disco como si fuera la nube (viene de dharmify).
 *
 * Sirve para desarrollar contra el OneDrive que sincroniza Windows. Ojo: ahí
 * los archivos suelen ser marcadores de «Archivos a pedido»; listar no los baja,
 * pero leer aunque sea el primer byte baja el archivo entero.
 */
class LectorLocal implements LectorDeNube
{
    public function verificar(string $raiz): ?string
    {
        return is_dir($raiz) ? null : 'La carpeta no existe o no se puede leer desde el servidor.';
    }

    public function contenido(string $raiz, string $carpeta): array
    {
        $directorio = $this->unir($raiz, $carpeta);

        if (! is_dir($directorio)) {
            throw new RuntimeException('La carpeta no existe.');
        }

        $items = [];

        foreach (new FilesystemIterator($directorio, FilesystemIterator::SKIP_DOTS) as $item) {
            if (! $item instanceof SplFileInfo) {
                continue;
            }

            $items[] = new ArchivoEnLaNube(
                ruta: ltrim(trim($carpeta, '/').'/'.$item->getFilename(), '/'),
                nombre: $item->getFilename(),
                bytes: $item->isFile() ? (int) $item->getSize() : 0,
                esCarpeta: $item->isDir(),
            );
        }

        return $items;
    }

    public function archivos(string $raiz, string $carpeta): array
    {
        $directorio = $this->unir($raiz, $carpeta);

        if (! is_dir($directorio)) {
            throw new RuntimeException('La carpeta no existe.');
        }

        $base = rtrim(str_replace('\\', '/', $raiz), '/');
        $items = [];

        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterador as $archivo) {
            if (! $archivo->isFile()) {
                continue;
            }

            $completa = str_replace('\\', '/', $archivo->getPathname());

            $items[] = new ArchivoEnLaNube(
                ruta: ltrim(mb_substr($completa, mb_strlen($base)), '/'),
                nombre: $archivo->getFilename(),
                bytes: (int) $archivo->getSize(),
            );
        }

        return $items;
    }

    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes, int $paralelo = 3): void
    {
        foreach ($rutas as $ruta) {
            $fh = @fopen($this->unir($raiz, $ruta), 'rb');
            $datos = $fh ? fread($fh, max(1, $bytes)) : false;

            if ($fh) {
                fclose($fh);
            }

            $alLlegar($ruta, $datos !== false && $datos !== '' ? $datos : null);
        }
    }

    public function traer(string $raiz, string $ruta, string $destino): bool
    {
        $origen = $this->unir($raiz, $ruta);

        if (! is_file($origen)) {
            return false;
        }

        @mkdir(dirname($destino), 0775, true);

        return copy($origen, $destino);
    }

    private function unir(string $raiz, string $ruta): string
    {
        $raiz = rtrim(str_replace('\\', '/', $raiz), '/');
        $ruta = trim($ruta, '/');

        return $ruta === '' ? $raiz : $raiz.'/'.$ruta;
    }
}
