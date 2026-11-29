<?php

namespace App\Http\Controllers;

use App\Models\Album;
use Inertia\Inertia;
use Inertia\Response;

class BibliotecaController extends Controller
{
    public function index(): Response
    {
        $albums = Album::query()
            ->withCount('pistas')
            ->orderByRaw('interprete is null')
            ->orderBy('interprete')
            ->orderBy('titulo')
            ->get()
            ->map(fn (Album $a) => [
                'id' => $a->id,
                'titulo' => $a->titulo,
                'interprete' => $a->interprete,
                'anio' => $a->anio,
                'portada' => $a->urlPortada(),
                'pistas' => $a->pistas_count,
                'revisar' => $a->revisar,
            ]);

        return Inertia::render('Biblioteca', [
            'albums' => $albums,
        ]);
    }
}
