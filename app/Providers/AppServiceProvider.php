<?php

namespace App\Providers;

use App\Models\User;
use App\Usuarios\AvisarCuentaEnEspera;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        /*
         * Quien se registró con un email de ADMIN_EMAILS recién es admin cuando
         * prueba que el email es suyo. Cualquier otro queda pendiente, y recién
         * ahí se les avisa a los admins: antes podía ser un registro falso.
         */
        Event::listen(Verified::class, function (Verified $evento) {
            if ($evento->user instanceof User) {
                $evento->user->aplicarAdminEmails();
                $evento->user->save();

                app(AvisarCuentaEnEspera::class)($evento->user);
            }
        });

        /*
         * Traer un tema de la nube pone a rclone a bajar un archivo entero: sin
         * límite, cualquiera con acceso podría llenar el disco o la cuota de
         * procesos del hosting. Escuchar no lo usa más de una vez por tema.
         */
        RateLimiter::for('traer', fn (Request $request) => Limit::perMinute(30)->by('traer|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // El reproductor avisa cada medio minuto, y al cambiar de tema: saltear muchos seguidos suma.
        RateLimiter::for('escuchas', fn (Request $request) => Limit::perMinute(120)->by('escuchas|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
    }
}
