<?php

namespace App\Providers;

use App\Actions\Fortify\CrearUsuario;
use App\Actions\Fortify\RestablecerClave;
use App\Http\Responses\LinkDeClaveSiempreIgual;
use App\Models\Lugar;
use App\Services\IngresoConGoogleService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Las pantallas de ingreso con email y contraseña. Fortify pone las rutas y la
 * lógica (límite de intentos, tokens, firma de los links); acá van las páginas.
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // «Olvidé mi contraseña» no dice si el email tiene cuenta.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, LinkDeClaveSiempreIgual::class);
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CrearUsuario::class);
        Fortify::resetUserPasswordsUsing(RestablecerClave::class);

        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'googleConfigurado' => IngresoConGoogleService::configurado(),
            'errorDeIngreso' => $request->session()->get('errorDeIngreso'),
            'aviso' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Registro', [
            'googleConfigurado' => IngresoConGoogleService::configurado(),
            'lugares' => Lugar::paraElegir(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/OlvideClave', [
            'aviso' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/NuevaClave', [
            'email' => $request->string('email')->toString(),
            'token' => $request->route('token'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/ConfirmarEmail', [
            'email' => $request->user()?->email,
            'reenviado' => $request->session()->get('status') === Fortify::VERIFICATION_LINK_SENT,
        ]));

        RateLimiter::for('login', function (Request $request) {
            return [
                // Una cuenta desde un lugar: frena a quien adivina una clave.
                Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request)),
                // Muchas cuentas desde un lugar: frena a quien prueba una clave en todas.
                Limit::perMinute(20)->by('login-ip|'.$request->ip()),
            ];
        });

        /*
         * Registrarse y pedir el link de «olvidé mi contraseña» mandan un mail
         * cada vez. Sin límite, un script agota el cupo diario del correo del
         * hosting y ensucia la reputación del dominio.
         */
        RateLimiter::for('fortify', function (Request $request) {
            if (! $request->isMethod('POST')) {
                return Limit::none();
            }

            $ip = (string) $request->ip();

            return match (true) {
                $request->routeIs('register.store') => Limit::perHour(5)->by('registro|'.$ip),
                $request->routeIs('password.email') => [
                    Limit::perHour(5)->by('olvide|'.$ip),
                    Limit::perHour(3)->by('olvide|'.mb_strtolower($request->string('email')->trim()->toString())),
                ],
                default => Limit::none(),
            };
        });
    }
}
