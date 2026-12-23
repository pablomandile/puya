<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Album;
use App\Models\Pista;
use App\Nube\TraerPista;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PistaController extends Controller
{
    /**
     * Corregir los tags de una pista. Se guarda sólo en la base: el MP3 no se
     * toca, y el que se descarga sale con sus tags originales.
     */
    public function update(Request $request, Pista $pista): RedirectResponse
    {
        // El admin de un Centro corrige lo que se ve en su Centro; el superadmin, todo.
        $this->soloSiLoPuedeVer($pista->esEscuchablePara($this->usuario($request)));

        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'interprete' => ['nullable', 'string', 'max:255'],
            'compositor' => ['nullable', 'string', 'max:255'],
            'numero' => ['nullable', 'integer', 'between:1,999'],
            'disco' => ['nullable', 'integer', 'between:1,99'],
        ]);

        $pista->fill($datos);
        $cambio = $pista->isDirty();
        $pista->tags_editados_en = now();
        $pista->save();

        if ($cambio) {
            Actividad::registrar($this->usuario($request), $pista->album, "Corrigió los datos de «{$pista->titulo}»");
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pista actualizada.']);

        return back();
    }

    /**
     * Trae la pista de la nube al servidor. La usa «Traer al servidor» y, en
     * el paso 3, el play de algo que está sólo en la nube.
     */
    public function traer(Request $request, Pista $pista, TraerPista $traer): JsonResponse
    {
        $this->soloSiLoPuedeVer($pista->esEscuchablePara($this->usuario($request)));

        $estado = $traer($pista);

        return response()->json(['estado' => $estado], match ($estado) {
            TraerPista::LISTO => 200,
            TraerPista::TRAYENDO => 202,
            TraerPista::NO_DISPONIBLE => 404,
            default => 502,
        });
    }

    /** Lo que la pantalla pregunta mientras espera. Nunca se cachea. */
    public function estado(Request $request, Pista $pista): JsonResponse
    {
        $this->soloSiLoPuedeVer($pista->esEscuchablePara($this->usuario($request)));

        return response()->json([
            'enServer' => $pista->estaEnElServer(),
            'enNube' => $pista->en_nube,
            // Traída sólo para una descarga (ver AudioController::prepararTemporal).
            'temporal' => $pista->tieneTemporal(),
        ])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, Pista $pista): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($pista->esEscuchablePara($usuario));

        $album = $pista->album;

        if (! $album->loPuedeBorrar($usuario)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => Album::SE_VE_EN_OTROS_LUGARES]);

            return back();
        }

        $pista->delete();

        // Un álbum sin pistas no tiene nada que mostrar.
        if (! $album->pistas()->exists()) {
            Actividad::registrar($usuario, $album, "Borró «{$pista->titulo}», su última pista, y con ella el álbum");
            $album->delete();

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Se borró la pista y el álbum quedó vacío, así que también se borró.']);

            return to_route('inicio');
        }

        Actividad::registrar($usuario, $album, "Borró la pista «{$pista->titulo}»");
        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró «{$pista->titulo}»."]);

        return back();
    }
}
