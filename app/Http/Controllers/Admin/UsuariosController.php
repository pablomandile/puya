<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lugar;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quién puede escuchar, con qué rol y en qué lugares.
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
            ->with('lugares:id')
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
                'confirmado' => $u->email_verified_at !== null,
                'conGoogle' => $u->google_id !== null,
                'lugares' => $u->lugares->modelKeys(),
                'desde' => $u->created_at?->toIso8601String(),
                'esYo' => $u->is($request->user()),
            ]);

        return Inertia::render('admin/Usuarios', [
            'usuarios' => $usuarios,
            'filtro' => $filtro,
            'pendientes' => User::query()->where('estado', User::ESTADO_PENDIENTE)->count(),
            'lugares' => Lugar::paraElegir(),
        ]);
    }

    public function estado(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in([User::ESTADO_APROBADO, User::ESTADO_BLOQUEADO])],
            'lugares_vistos' => ['sometimes', 'array'],
            'lugares_vistos.*' => ['integer'],
        ]);

        if ($datos['estado'] === User::ESTADO_APROBADO && $usuario->email_verified_at === null) {
            return $this->rechazar('Todavía no confirmó su email.');
        }

        /*
         * Mientras espera, la persona puede cambiar sus lugares. Si lo hizo
         * mientras el admin la revisaba, se aprobaría con lugares que el admin
         * no vio: se frena y la lista se recarga con los de ahora.
         */
        if ($datos['estado'] === User::ESTADO_APROBADO && isset($datos['lugares_vistos'])) {
            $vistos = $request->collect('lugares_vistos')->map(fn (mixed $id) => (int) $id)->unique()->sort()->values()->all();
            $ahora = $usuario->lugares()->pluck('lugares.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($vistos !== $ahora) {
                return $this->rechazar("{$usuario->name} cambió sus lugares mientras lo revisabas: fijate de nuevo.");
            }
        }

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
        if ($datos['rol'] !== User::ROL_COORDINADOR && ! $usuario->estaAprobado()) {
            return $this->rechazar('Primero aprobá la cuenta.');
        }

        $usuario->rol = $datos['rol'];
        $usuario->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match ($datos['rol']) {
                User::ROL_ADMIN => "{$usuario->name} ahora es administrador.",
                User::ROL_EDITOR => "{$usuario->name} ahora es editor: también edita playlists y scripts de otros.",
                default => "{$usuario->name} ahora es coordinador.",
            },
        ]);

        return back();
    }

    public function lugares(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate([
            'lugares' => ['present', 'array'],
            'lugares.*' => ['integer', Rule::exists(Lugar::class, 'id')],
        ]);

        $usuario->lugares()->sync($datos['lugares']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se guardaron los lugares de {$usuario->name}."]);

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
