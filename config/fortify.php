<?php

use Laravel\Fortify\Features;

/*
 * Ingreso con email y contraseña, además de Google. Sólo lo que Puya usa:
 * registro, blanqueo de contraseña y confirmación del email. Sin 2FA ni passkeys.
 */
return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    // Adónde va después de entrar o registrarse. El middleware `aprobado` lo
    // desvía a la espera si todavía no lo habilitaron.
    'home' => '/',

    'redirects' => [
        'logout' => '/login',
    ],

    'prefix' => '',

    'domain' => null,

    // `fortify` frena el registro y «olvidé mi contraseña» (cada uno manda un
    // mail): ver FortifyServiceProvider. Al resto no le pone límite.
    'middleware' => ['web', 'throttle:fortify'],

    'limiters' => [
        'login' => 'login',
    ],

    'views' => true,

    // Las URLs que ve la persona, en castellano como el resto de la app.
    // Anidadas: Fortify las lee con config('fortify.paths.password.request'),
    // así que una clave plana 'password.request' se ignora sin avisar.
    'paths' => [
        'register' => '/registro',
        'password' => [
            'request' => '/olvide-mi-clave',
            'email' => '/olvide-mi-clave',
            'reset' => '/nueva-clave/{token}',
            'update' => '/nueva-clave',
        ],
        'verification' => [
            'notice' => '/confirmar-email',
            'verify' => '/confirmar-email/{id}/{hash}',
            'send' => '/confirmar-email/reenviar',
        ],
    ],

    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
    ],

];
