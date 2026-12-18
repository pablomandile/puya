<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Lugar;
use App\Models\User;
use App\Usuarios\AvisarCuentaEnEspera;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La espera de quien ya tiene cuenta pero todavía no puede escuchar. El
 * ingreso, el registro y la salida los pone Fortify (y Google, GoogleController).
 */
class SesionController extends Controller
{
    public function espera(Request $request): Response|RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        if ($usuario->estaAprobado()) {
            return redirect()->route('inicio');
        }

        return Inertia::render('auth/Espera', [
            'bloqueado' => $usuario->estado === User::ESTADO_BLOQUEADO,
            // Quien entró con Google no pasó por el registro: elige sus lugares acá.
            'lugares' => Lugar::paraElegir(),
            'misLugares' => $usuario->idsDeLugares(),
        ]);
    }

    /**
     * Mientras espera, la persona corrige a qué lugares va. Después de la
     * aprobación, sólo un admin los cambia.
     */
    public function lugares(Request $request, AvisarCuentaEnEspera $avisar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($usuario->estado === User::ESTADO_PENDIENTE, 403);

        $datos = $request->validate([
            'lugares' => ['present', 'array'],
            'lugares.*' => ['integer', Rule::exists(Lugar::class, 'id')],
        ]);

        $cambios = $usuario->lugares()->sync($datos['lugares']);

        // Los admins de los Centros que acaba de sumar se enteran de que espera.
        $nuevos = array_values(array_map(intval(...), $cambios['attached']));
        if ($nuevos !== []) {
            $avisar($usuario, $nuevos);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Listo: el administrador va a ver tus lugares.']);

        return back();
    }
}
