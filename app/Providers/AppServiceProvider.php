<?php

namespace App\Providers;

use App\Models\User;
use App\Usuarios\AvisarCuentaEnEspera;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
