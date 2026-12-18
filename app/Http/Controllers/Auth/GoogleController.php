<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IngresoConGoogleService;
use App\Support\CuentaDeGoogle;
use App\Support\IngresoRechazado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as RespuestaDeSocialite;
use Throwable;

/**
 * Ingreso con Google, la única puerta de entrada a Puya.
 */
class GoogleController extends Controller
{
    public function __construct(private readonly IngresoConGoogleService $ingreso) {}

    public function redirigir(): RespuestaDeSocialite|RedirectResponse
    {
        abort_unless(IngresoConGoogleService::configurado(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function volver(Request $request): RedirectResponse
    {
        abort_unless(IngresoConGoogleService::configurado(), 404);

        // Canceló en la pantalla de Google: no es un error, vuelve al login sin cartel.
        if ($request->has('error')) {
            return redirect()->route('login');
        }

        try {
            $usuario = $this->ingreso->resolver(
                CuentaDeGoogle::desdeSocialite(Socialite::driver('google')->user()),
            );
        } catch (IngresoRechazado $e) {
            Log::warning('Se rechazó un ingreso con Google.', ['motivo' => $e->getMessage()]);

            return redirect()->route('login')->with('errorDeIngreso', $e->getMessage());
        } catch (Throwable $e) {
            /*
             * El detalle va al log y no a la pantalla: los mensajes de Socialite
             * traen partes de la respuesta de Google que no le dicen nada al
             * usuario y pueden incluir datos de la cuenta.
             */
            Log::warning('Falló el ingreso con Google.', ['excepcion' => $e->getMessage()]);

            /*
             * Por la sesión y no por un toast: la vuelta de Google es una carga
             * de página completa y el Toaster vive en el layout de la app, no en
             * el del login. Así lo muestra el login en línea.
             */
            return redirect()->route('login')
                ->with('errorDeIngreso', 'No pudimos entrar con Google. Probá de nuevo en un momento.');
        }

        Auth::login($usuario, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('inicio'));
    }
}
