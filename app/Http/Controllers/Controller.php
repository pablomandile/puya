<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Quien hace el pedido. Las rutas que lo usan ya exigen sesión. */
    protected function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }

    /**
     * Lo que no está habilitado para esta persona no existe: 404 y no 403, para
     * no contar qué hay en la biblioteca.
     */
    protected function soloSiLoPuedeVer(bool $puede): void
    {
        abort_unless($puede, 404);
    }
}
