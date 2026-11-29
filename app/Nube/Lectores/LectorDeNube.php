<?php

namespace App\Nube\Lectores;

use App\Nube\ArchivoEnLaNube;

/**
 * Lo que Puya necesita de una nube (viene de dharmify, recortado).
 *
 * Dos implementaciones: rclone en el servidor, y una carpeta del disco en
 * desarrollo (el OneDrive que sincroniza Windows). El resto del código no sabe
 * cuál le tocó.
 */
interface LectorDeNube
{
    /** null si se puede leer; si no, el motivo, para mostrárselo al admin. */
    public function verificar(string $raiz): ?string;

    /**
     * Lo que hay en una carpeta, sin entrar en las subcarpetas.
     *
     * @return list<ArchivoEnLaNube>
     */
    public function contenido(string $raiz, string $carpeta): array;

    /**
     * Todos los archivos de una carpeta y sus subcarpetas (un CD doble suele
     * venir como «CD1» y «CD2»).
     *
     * @return list<ArchivoEnLaNube>
     */
    public function archivos(string $raiz, string $carpeta): array;

    /**
     * Los primeros bytes de varios archivos, avisando por cada uno apenas llega.
     * Ahí viven los tags y la carátula: no hace falta bajar el MP3 entero.
     *
     * @param  list<string>  $rutas
     * @param  callable(string, ?string): void  $alLlegar  recibe (ruta, bytes o null si falló)
     */
    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes, int $paralelo = 3): void;

    /** Trae un archivo completo al servidor. */
    public function traer(string $raiz, string $ruta, string $destino): bool;
}
