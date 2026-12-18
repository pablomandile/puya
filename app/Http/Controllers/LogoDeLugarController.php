<?php

namespace App\Http\Controllers;

use App\Models\Lugar;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * El logo de un lugar. Público: se ve también en el registro, antes de tener
 * cuenta. Siempre es un PNG que rehízo NormalizarLogo.
 */
class LogoDeLugarController extends Controller
{
    public function __invoke(Lugar $lugar): BinaryFileResponse
    {
        abort_unless($lugar->logo && Storage::disk('local')->exists($lugar->logo), 404);

        return response()->file(Storage::disk('local')->path($lugar->logo), [
            'Content-Type' => 'image/png',
            // La URL lleva ?v= con la fecha del lugar: se puede cachear fuerte.
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
