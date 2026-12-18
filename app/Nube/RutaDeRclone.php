<?php

namespace App\Nube;

/**
 * Qué se le puede pasar a rclone como raíz de una nube.
 *
 * rclone acepta mucho más que «remoto:carpeta»: un camino suelto (`/home/...`)
 * lee el disco del servidor, `:http,url=...:` o `:sftp,...` arman una conexión
 * al vuelo, y algo que empiece con `-` lo toma como una opción. Por eso sólo
 * vale un remoto configurado, por su nombre: con eso rclone únicamente habla
 * con las nubes que ya están en su rclone.conf.
 */
final class RutaDeRclone
{
    /**
     * Un nombre de remoto de 2 caracteres o más (así `C:` de Windows no
     * cuenta), sin comas ni parámetros, seguido de `:`.
     */
    private const REMOTO = '/^[A-Za-z0-9_][A-Za-z0-9_. -]+:/';

    public static function esValida(string $raiz): bool
    {
        if (preg_match(self::REMOTO, $raiz, $m) !== 1) {
            return false;
        }

        return self::carpetaValida(substr($raiz, strlen($m[0])));
    }

    /** Una carpeta adentro de la nube: sin `..` que la saque de la raíz. */
    public static function carpetaValida(string $carpeta): bool
    {
        return ! in_array('..', preg_split('#[/\\\\]#', $carpeta) ?: [], true);
    }
}
