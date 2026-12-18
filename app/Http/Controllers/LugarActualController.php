<?php

namespace App\Http\Controllers;

use App\Http\Middleware\LugarActual;
use App\Models\Lugar;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «¿Dónde estás?»: al entrar, quien pertenece a varios lugares elige en cuál
 * está, y toma el rol que tiene ahí. Lo puede cambiar cuando quiera.
 */
class LugarActualController extends Controller
{
    public function elegir(Request $request): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('LugarActual', [
            'lugares' => $usuario->lugares()
                ->orderByRaw('tipo = ? desc', [Lugar::TIPO_CENTRO])
                ->orderBy('nombre')
                ->get()
                ->map(fn (Lugar $l) => [
                    ...$l->paraLaVista(),
                    'rol' => $l->tipo === Lugar::TIPO_CENTRO ? (string) $l->getRelation('pivot')->getAttribute('rol') : User::ROL_COORDINADOR,
                ]),
            'actual' => $usuario->lugarActual?->id,
        ]);
    }

    public function establecer(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $datos = $request->validate(['lugar' => ['required', 'integer']]);

        // Sólo uno de los suyos: el id de otro no lo hace pertenecer.
        $lugar = $usuario->lugares()->whereKey((int) $datos['lugar'])->first();
        abort_if($lugar === null, 422, 'No estás en ese lugar.');

        $request->session()->put(LugarActual::SESION, $lugar->id);

        $rol = $lugar->tipo === Lugar::TIPO_CENTRO ? (string) $lugar->getRelation('pivot')->getAttribute('rol') : User::ROL_COORDINADOR;
        $como = match ($rol) {
            User::ROL_ADMIN => 'admin',
            User::ROL_EDITOR => 'editor',
            default => 'coordinador',
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "Estás en {$lugar->nombre}, como {$como}."]);

        return redirect()->route('inicio');
    }
}
