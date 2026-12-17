<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quién puede escuchar y quién administra.
 */
class UsuariosController extends Controller
{
    public function index(Request $request): Response
    {
        $filtro = $request->query('estado');

        if (! in_array($filtro, [User::ESTADO_PENDIENTE, User::ESTADO_APROBADO, User::ESTADO_BLOQUEADO], true)) {
            $filtro = null;
        }

        $usuarios = User::query()
            ->when($filtro, fn ($q) => $q->where('estado', $filtro))
            // Los pendientes arriba: son los que esperan una respuesta.
            ->orderByRaw('case estado when ? then 0 when ? then 1 else 2 end', [
                User::ESTADO_PENDIENTE,
                User::ESTADO_APROBADO,
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar' => $u->avatar_url,
                'rol' => $u->rol,
                'estado' => $u->estado,
                'desde' => $u->created_at?->toIso8601String(),
                'esYo' => $u->is($request->user()),
            ]);

        return Inertia::render('admin/Usuarios', [
            'usuarios' => $usuarios,
            'filtro' => $filtro,
            'pendientes' => User::query()->where('estado', User::ESTADO_PENDIENTE)->count(),
        ]);
    }

    public function estado(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in([User::ESTADO_APROBADO, User::ESTADO_BLOQUEADO])],
        ]);

        if ($datos['estado'] === User::ESTADO_BLOQUEADO && $this->esElUltimoAdmin($usuario)) {
            return $this->rechazar('No se puede bloquear al único administrador.');
        }

        $usuario->estado = $datos['estado'];

        if ($datos['estado'] === User::ESTADO_APROBADO && $usuario->aprobado_en === null) {
            $usuario->aprobado_en = now();
            $usuario->aprobado_por = $request->user()->id;
        }

        $usuario->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $datos['estado'] === User::ESTADO_APROBADO
                ? "{$usuario->name} ya puede escuchar."
                : "{$usuario->name} quedó bloqueado.",
        ]);

        return back();
    }

    public function rol(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate([
            'rol' => ['required', Rule::in(User::ROLES)],
        ]);

        if ($datos['rol'] !== User::ROL_ADMIN && $this->esElUltimoAdmin($usuario)) {
            return $this->rechazar('Tiene que quedar al menos un administrador.');
        }

        // Un admin o un editor tiene que poder entrar: primero se aprueba la cuenta.
        if ($datos['rol'] !== User::ROL_USUARIO && ! $usuario->estaAprobado()) {
            return $this->rechazar('Primero aprobá la cuenta.');
        }

        $usuario->rol = $datos['rol'];
        $usuario->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match ($datos['rol']) {
                User::ROL_ADMIN => "{$usuario->name} ahora es administrador.",
                User::ROL_EDITOR => "{$usuario->name} ahora es editor: arma scripts y edita cualquier playlist.",
                default => "{$usuario->name} ahora es usuario.",
            },
        ]);

        return back();
    }

    private function esElUltimoAdmin(User $usuario): bool
    {
        return $usuario->esAdmin() && User::query()->admins()->count() === 1;
    }

    private function rechazar(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return back();
    }
}
