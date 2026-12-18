<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Responses\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;

/**
 * «Olvidé mi contraseña» contesta lo mismo exista o no la cuenta.
 *
 * Si no, la pantalla sirve para averiguar qué emails tienen cuenta en Puya. Lo
 * mismo con el «esperá antes de pedir otro», que sólo puede pasarle a un email
 * que existe. El mail, claro, sólo sale si la cuenta existe.
 */
class LinkDeClaveSiempreIgual extends FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        if (in_array($this->status, [Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
            return (new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT))->toResponse($request);
        }

        return parent::toResponse($request);
    }
}
