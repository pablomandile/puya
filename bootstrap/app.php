<?php

use App\Http\Middleware\Aprobado;
use App\Http\Middleware\BarrerTemporales;
use App\Http\Middleware\CabecerasDeSeguridad;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LugarActual;
use App\Http\Middleware\RegistrarVisita;
use App\Http\Middleware\SoloAdministrador;
use App\Http\Middleware\SoloEditor;
use App\Http\Middleware\SoloSuperadministrador;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(CabecerasDeSeguridad::class);

        $middleware->web(append: [
            HandleAppearance::class,
            // Antes de Inertia: el rol que comparte depende del lugar elegido.
            LugarActual::class,
            // Después de LugarActual: anota desde qué lugar entra (estadísticas).
            RegistrarVisita::class,
            HandleInertiaRequests::class,
            /*
             * Con un preload por chunk el header `Link` pasó los 8 KB en otra app
             * de este hosting y LiteSpeed lo cortó con un 500 sin nada en el log.
             * Veinte alcanzan para lo que importa en la primera pintada.
             */
            AddLinkHeadersForPreloadedAssets::using(20),
            BarrerTemporales::class,
        ]);

        $middleware->alias([
            'aprobado' => Aprobado::class,
            'admin' => SoloAdministrador::class,
            'superadmin' => SoloSuperadministrador::class,
            'editor' => SoloEditor::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
