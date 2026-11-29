<?php

namespace App\Http\Controllers;

use App\Models\Pista;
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
