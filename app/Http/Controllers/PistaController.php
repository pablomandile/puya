<?php

namespace App\Http\Controllers;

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
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'interprete' => ['nullable', 'string', 'max:255'],
            'compositor' => ['nullable', 'string', 'max:255'],
            'numero' => ['nullable', 'integer', 'between:1,999'],
            'disco' => ['nullable', 'integer', 'between:1,99'],
        ]);

        $pista->fill($datos);
        $pista->tags_editados_en = now();
        $pista->save();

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

    public function destroy(Pista $pista): RedirectResponse
    {
        $album = $pista->album;
        $pista->delete();

        // Un álbum sin pistas no tiene nada que mostrar.
        if (! $album->pistas()->exists()) {
            $album->delete();

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Se borró la pista y el álbum quedó vacío, así que también se borró.']);

            return to_route('inicio');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró «{$pista->titulo}»."]);

        return back();
    }
}
