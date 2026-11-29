<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IngresoConGoogleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class SesionController extends Controller
{
    public function login(Request $request): Response
    {
        return Inertia::render('auth/Login', [
            'googleConfigurado' => IngresoConGoogleService::configurado(),
            'errorDeIngreso' => $request->session()->get('errorDeIngreso'),
        ]);
    }

    /**
     * La pantalla para quien entró con Google pero todavía no puede escuchar.
     */
    public function espera(Request $request): Response|RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        if ($usuario->estaAprobado()) {
            return redirect()->route('inicio');
        }

        return Inertia::render('auth/Espera', [
            'bloqueado' => $usuario->estado === User::ESTADO_BLOQUEADO,
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
