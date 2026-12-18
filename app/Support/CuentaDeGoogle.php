<?php

namespace App\Support;

use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as UsuarioDeSocialite;

/**
 * Los datos de Google que a Puya le interesan, ya normalizados.
 *
 * Existe para que el servicio de ingreso no dependa de la forma exacta del
 * objeto de Socialite: así se puede construir a mano en los tests sin simular
 * media librería.
 */
class CuentaDeGoogle
{
    public function __construct(
        public readonly string $id,
        public readonly string $email,
        public readonly string $nombre,
        public readonly ?string $avatar = null,
        public readonly bool $emailVerificado = true,
    ) {}

    public static function desdeSocialite(UsuarioDeSocialite $usuario): self
    {
        return new self(
            id: (string) $usuario->getId(),
            // Google devuelve el email tal como lo escribió el usuario; se
            // normaliza acá porque después se compara con ADMIN_EMAILS.
            email: mb_strtolower(trim((string) $usuario->getEmail())),
            nombre: (string) ($usuario->getName() ?: $usuario->getNickname() ?: 'Sin nombre'),
            avatar: $usuario->getAvatar() ?: null,
            // Una cuenta de Google puede tener un email que Google no confirmó
            // (las de Workspace con dominios propios, por ejemplo). Sin el dato,
            // no se da por confirmado.
            emailVerificado: self::confirmado($usuario),
        );
    }

    private static function confirmado(UsuarioDeSocialite $usuario): bool
    {
        $crudo = $usuario instanceof AbstractUser ? $usuario->getRaw() : [];
        $dato = $crudo['email_verified'] ?? $crudo['verified_email'] ?? false;

        return $dato === true || $dato === 'true';
    }
}
