<?php

namespace App\Http\Controllers;

use App\Models\Escucha;
use App\Models\Pista;
use App\Models\Playlist;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * El reproductor avisa cuánto lleva escuchado un tema (para las estadísticas).
 * Manda siempre el total de esa vez, con la misma `clave`: el primer aviso
 * crea la escucha y los siguientes la actualizan. Nunca baja, y no pasa de lo
 * que dura el tema (más un margen, por si se repitió un tramo).
 */
class EscuchaController extends Controller
{
    /** Lo que puede sumar de más una escucha sobre lo que dura el tema. */
    private const MARGEN_SEG = 60;

    public function store(Request $request): Response
    {
        $datos = $request->validate([
            'clave' => ['required', 'uuid'],
            'pista' => ['required', 'integer'],
            'playlist' => ['nullable', 'integer'],
            'segundos' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        $usuario = $this->usuario($request);
        $pista = Pista::query()->find((int) $datos['pista'], ['id', 'album_id', 'duracion_seg']);

        if ($pista === null) {
            return response()->noContent();
        }

        $segundos = min((int) $datos['segundos'], (int) $pista->duracion_seg + self::MARGEN_SEG);
        $escucha = Escucha::query()->where('clave', $datos['clave'])->first();

        if ($escucha === null) {
            $playlist = isset($datos['playlist']) ? Playlist::query()->whereKey((int) $datos['playlist'])->value('id') : null;

            Escucha::query()->create([
                'clave' => $datos['clave'],
                'user_id' => $usuario->id,
                'lugar_id' => $usuario->lugarActual?->id,
                'pista_id' => $pista->id,
                'album_id' => $pista->album_id,
                'playlist_id' => $playlist,
                'segundos' => $segundos,
            ]);
        } elseif ($escucha->user_id === $usuario->id && $segundos > $escucha->segundos) {
            $escucha->update(['segundos' => $segundos]);
        }

        return response()->noContent();
    }
}
