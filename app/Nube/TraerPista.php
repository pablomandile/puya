<?php

namespace App\Nube;

use App\Models\Pista;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Trae una pista de la nube al servidor, para poder escucharla.
 *
 * Corre dentro de la request (no hay cola: haría falta un cron) y la pantalla
 * espera. Un lock evita que dos personas que le dan play a la vez la bajen dos
 * veces; la segunda recibe «trayendo» y pregunta de nuevo en unos segundos.
 */
class TraerPista
{
    public const LISTO = 'listo';

    public const TRAYENDO = 'trayendo';

    public const NO_DISPONIBLE = 'no_disponible';

    public const ERROR = 'error';

    public function __invoke(Pista $pista): string
    {
        if ($pista->estaEnElServer()) {
            $this->marcar($pista, true);

            return self::LISTO;
        }

        $fuente = $pista->album->fuente;

        if (! $pista->en_nube || $fuente === null || $pista->ruta_en_nube === null) {
            return self::NO_DISPONIBLE;
        }

        $lock = Cache::lock("traer-pista-{$pista->id}", 1800);

        if (! $lock->get()) {
            return self::TRAYENDO;
        }

        try {
            @set_time_limit(900);

            $destino = Storage::disk('local')->path($pista->archivo);
            // A un nombre aparte y después se renombra: un archivo a medio bajar
            // nunca queda con el nombre del bueno.
            $parcial = $destino.'.parcial';
            @unlink($parcial);

            if (! $fuente->lector()->traer($fuente->ruta, $pista->ruta_en_nube, $parcial) || ! @rename($parcial, $destino)) {
                @unlink($parcial);

                return self::ERROR;
            }

            $this->marcar($pista, true);

            return self::LISTO;
        } finally {
            $lock->release();
        }
    }

    private function marcar(Pista $pista, bool $enServer): void
    {
        if ($pista->en_server !== $enServer) {
            $pista->forceFill(['en_server' => $enServer])->save();
        }
    }
}
