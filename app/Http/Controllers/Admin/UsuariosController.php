<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Lugar;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quién puede escuchar, en qué lugares y con qué rol en cada uno.
 *
 * El superadmin ve y toca a todos: aprueba, bloquea, nombra superadmins y
 * maneja todos los lugares. El admin de un Centro ve a las personas de su
 * Centro (también a las pendientes que lo pidieron): las aprueba, las suma o
 * las saca de su Centro y les cambia el rol ahí. Bloquear una cuenta entera
 * es del superadmin: la persona puede estar en otros lugares.
 */
class UsuariosController extends Controller
{
    public function index(Request $request): Response
    {
        $yo = $this->usuario($request);
        $administra = $yo->lugaresQueAdministra();
        $filtro = $request->query('estado');

        if (! in_array($filtro, [User::ESTADO_PENDIENTE, User::ESTADO_APROBADO, User::ESTADO_BLOQUEADO], true)) {
            $filtro = null;
        }

        $base = fn () => User::query()
            ->when($administra !== null, fn (Builder $q) => $q->whereHas('lugares', fn (Builder $l) => $l->whereIn('lugares.id', $administra)));

        $usuarios = $base()
            ->with(['lugares' => fn ($q) => $q->when($administra !== null, fn ($l) => $l->whereIn('lugares.id', $administra))])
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
                'superadmin' => $u->superadmin,
                'estado' => $u->estado,
                'confirmado' => $u->email_verified_at !== null,
                'conGoogle' => $u->google_id !== null,
                'lugares' => $u->lugares->map(fn (Lugar $l) => [
                    'id' => $l->id,
                    'rol' => $this->rolEn($l),
                ])->values(),
                'desde' => $u->created_at?->toIso8601String(),
                'esYo' => $u->is($yo),
            ]);

        return Inertia::render('admin/Usuarios', [
            'usuarios' => $usuarios,
            'filtro' => $filtro,
            'pendientes' => $base()->where('estado', User::ESTADO_PENDIENTE)->count(),
            'lugares' => $administra === null
                ? Lugar::paraElegir()
                : array_values(array_filter(Lugar::paraElegir(), fn (array $l) => in_array($l['id'], $administra, true))),
            'esSuperadmin' => $yo->esSuperadmin(),
        ]);
    }

    public function estado(Request $request, User $usuario): RedirectResponse
    {
        $yo = $this->usuario($request);

        $datos = $request->validate([
            'estado' => ['required', Rule::in([User::ESTADO_APROBADO, User::ESTADO_BLOQUEADO])],
            'lugares_vistos' => ['sometimes', 'array'],
            'lugares_vistos.*' => ['integer'],
        ]);

        // El admin de un Centro aprueba a quien pidió su Centro; bloquear o
        // desbloquear una cuenta entera es del superadmin.
        if (! $yo->esSuperadmin()) {
            abort_unless(
                $datos['estado'] === User::ESTADO_APROBADO
                    && $usuario->estado === User::ESTADO_PENDIENTE
                    && $this->estaEnLoQueAdministra($yo, $usuario),
                403,
            );
        }

        if ($datos['estado'] === User::ESTADO_APROBADO && $usuario->email_verified_at === null) {
            return $this->rechazar('Todavía no confirmó su email.');
        }

        /*
         * Mientras espera, la persona puede cambiar sus lugares. Si lo hizo
         * mientras el admin la revisaba, se aprobaría con lugares que el admin
         * no vio: se frena y la lista se recarga con los de ahora. El admin de
         * un Centro ve sólo su Centro: se compara eso.
         */
        if ($datos['estado'] === User::ESTADO_APROBADO && isset($datos['lugares_vistos'])) {
            $administra = $yo->lugaresQueAdministra();
            $vistos = $request->collect('lugares_vistos')->map(fn (mixed $id) => (int) $id)->unique()->sort()->values()->all();
            $ahora = $usuario->lugares()
                ->when($administra !== null, fn ($q) => $q->whereIn('lugares.id', $administra))
                ->pluck('lugares.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($vistos !== $ahora) {
                return $this->rechazar("{$usuario->name} cambió sus lugares mientras lo revisabas: fijate de nuevo.");
            }
        }

        if ($datos['estado'] === User::ESTADO_BLOQUEADO && $this->esElUltimoSuperadmin($usuario)) {
            return $this->rechazar('No se puede bloquear al único superadministrador.');
        }

        $estabaPendiente = $usuario->estado === User::ESTADO_PENDIENTE;
        $usuario->estado = $datos['estado'];

        if ($datos['estado'] === User::ESTADO_APROBADO && $usuario->aprobado_en === null) {
            $usuario->aprobado_en = now();
            $usuario->aprobado_por = $yo->id;
        }

        if ($usuario->isDirty('estado')) {
            Actividad::registrar($yo, $usuario, match (true) {
                $datos['estado'] === User::ESTADO_APROBADO => $estabaPendiente ? 'Aprobó la cuenta' : 'Desbloqueó la cuenta',
                $estabaPendiente => 'Rechazó la cuenta',
                default => 'Bloqueó la cuenta',
            });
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

    /** Su rol en uno de sus lugares. En un Anexo, sólo coordinador. */
    public function rol(Request $request, User $usuario): RedirectResponse
    {
        $yo = $this->usuario($request);

        $datos = $request->validate([
            'lugar' => ['required', 'integer'],
            'rol' => ['required', Rule::in(User::ROLES)],
        ]);

        abort_unless($yo->administraElLugar((int) $datos['lugar']), 403);

        $lugar = $usuario->lugares()->whereKey((int) $datos['lugar'])->first();

        if ($lugar === null) {
            return $this->rechazar("{$usuario->name} no está en ese lugar.");
        }

        if ($datos['rol'] !== User::ROL_COORDINADOR && $lugar->tipo === Lugar::TIPO_ANEXO) {
            return $this->rechazar('En un Anexo todos son coordinadores.');
        }

        // Un admin o un editor tiene que poder entrar: primero se aprueba la cuenta.
        if ($datos['rol'] !== User::ROL_COORDINADOR && ! $usuario->estaAprobado()) {
            return $this->rechazar('Primero aprobá la cuenta.');
        }

        $usuario->lugares()->updateExistingPivot($lugar->id, ['rol' => $datos['rol']]);
        Actividad::registrar($yo, $usuario, "Le puso el rol {$datos['rol']} en «{$lugar->nombre}»");

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match ($datos['rol']) {
                User::ROL_ADMIN => "{$usuario->name} ahora es admin en {$lugar->nombre}.",
                User::ROL_EDITOR => "{$usuario->name} ahora es editor en {$lugar->nombre}: también edita playlists y scripts de otros.",
                default => "{$usuario->name} ahora es coordinador en {$lugar->nombre}.",
            },
        ]);

        return back();
    }

    /** Nombrar o sacar un superadmin: sólo otro superadmin. */
    public function superadmin(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate(['superadmin' => ['required', 'boolean']]);
        $si = (bool) $datos['superadmin'];

        if (! $si && $this->esElUltimoSuperadmin($usuario)) {
            return $this->rechazar('Tiene que quedar al menos un superadministrador.');
        }

        if ($si && ! $usuario->estaAprobado()) {
            return $this->rechazar('Primero aprobá la cuenta.');
        }

        if ($usuario->superadmin !== $si) {
            Actividad::registrar($this->usuario($request), $usuario, $si ? 'Lo hizo superadmin' : 'Le quitó el superadmin');
        }

        $usuario->superadmin = $si;
        $usuario->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $si
                ? "{$usuario->name} ahora es superadministrador: ve y maneja todo."
                : "{$usuario->name} ya no es superadministrador.",
        ]);

        return back();
    }

    /**
     * A qué lugares va. El admin de un Centro sólo lo suma o lo saca de su
     * Centro; los demás lugares quedan como estaban. Quien entra a un lugar
     * entra como coordinador; quien sigue, conserva su rol.
     */
    public function lugares(Request $request, User $usuario): RedirectResponse
    {
        $yo = $this->usuario($request);

        $datos = $request->validate([
            'lugares' => ['present', 'array'],
            'lugares.*' => ['integer', Rule::exists(Lugar::class, 'id')],
        ]);

        $administra = $yo->lugaresQueAdministra();
        $pedidos = array_values(array_unique(array_map(intval(...), $datos['lugares'])));
        $antes = $usuario->idsDeLugares();

        $quedan = $administra === null
            ? $pedidos
            : array_values(array_unique([...array_diff($antes, $administra), ...array_intersect($pedidos, $administra)]));

        /*
         * El admin de un Centro no suma a su Centro a alguien pendiente: lo
         * podría aprobar aunque haya pedido otro lugar. Quien pidió su Centro
         * ya está ahí.
         */
        if ($administra !== null && array_diff($quedan, $antes) !== [] && ! $usuario->estaAprobado()) {
            return $this->rechazar('Sólo se suman al Centro cuentas ya aprobadas.');
        }

        $usuario->lugares()->sync($quedan);

        $sumo = array_diff($quedan, $antes);
        $saco = array_diff($antes, $quedan);
        if ($sumo !== [] || $saco !== []) {
            $nombres = Lugar::query()->whereKey([...$sumo, ...$saco])->pluck('nombre', 'id');
            $lista = fn (array $ids) => implode(', ', array_map(fn (int $id) => "«{$nombres[$id]}»", array_values($ids)));

            Actividad::registrar($yo, $usuario, implode('; ', array_filter([
                $sumo === [] ? null : 'Lo sumó a '.$lista($sumo),
                $saco === [] ? null : ($sumo === [] ? 'Lo sacó de ' : 'lo sacó de ').$lista($saco),
            ])));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se guardaron los lugares de {$usuario->name}."]);

        return back();
    }

    /** El rol que vale en ese lugar: en un Anexo, siempre coordinador. */
    private function rolEn(Lugar $lugar): string
    {
        if ($lugar->tipo !== Lugar::TIPO_CENTRO) {
            return User::ROL_COORDINADOR;
        }

        return (string) ($lugar->getRelation('pivot')->getAttribute('rol') ?? User::ROL_COORDINADOR);
    }

    private function estaEnLoQueAdministra(User $yo, User $usuario): bool
    {
        $administra = $yo->lugaresQueAdministra();

        return $administra === null || array_intersect($usuario->idsDeLugares(), $administra) !== [];
    }

    private function esElUltimoSuperadmin(User $usuario): bool
    {
        return $usuario->esSuperadmin() && User::query()->superadmins()->count() === 1;
    }

    private function rechazar(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return back();
    }
}
