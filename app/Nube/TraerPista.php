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

    /**
     * Después de esto, una copia temporal que nadie borró se da por abandonada.
     * Sobra: una copia vive lo que tarda en bajarse una pista.
     */
    public const HORAS_DE_UNA_TEMPORAL = 2;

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

    /**
     * Trae la pista a una copia temporal, sólo para descargarla: no pasa a
     * estar «en el servidor» y quien la pidió la borra apenas terminó (y, por
     * si nadie lo hace, la barre el middleware BarrerTemporales).
     *
     * Si ya está en el servidor no hace falta nada: se descarga de ahí.
     */
    public function temporal(Pista $pista): string
    {
        $this->barrerTemporalesViejos();

        if ($pista->estaEnElServer() || $pista->tieneTemporal()) {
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

            $destino = Storage::disk('local')->path($pista->archivoTemporal());
            $parcial = $destino.'.parcial';
            @unlink($parcial);

            if (! $fuente->lector()->traer($fuente->ruta, $pista->ruta_en_nube, $parcial) || ! @rename($parcial, $destino)) {
                @unlink($parcial);

                return self::ERROR;
            }

            /*
             * rclone le deja la fecha que tiene en la nube (puede ser de hace
             * años), y el barrido borra las temporales por fecha: sin esto, la
             * copia recién traída se podía borrar antes de que la descarguen.
             */
            @touch($destino);

            return self::LISTO;
        } finally {
            $lock->release();
        }
    }

    public function borrarTemporal(Pista $pista): void
    {
        Storage::disk('local')->delete($pista->archivoTemporal());
    }

    /**
     * Las copias temporales que nadie borró (se cortó la descarga, se cerró la
     * pestaña), y los `.parcial` de una bajada que se murió a la mitad.
     */
    public function barrerTemporalesViejos(): void
    {
        $disco = Storage::disk('local');
        $limite = now()->subHours(self::HORAS_DE_UNA_TEMPORAL)->getTimestamp();

        foreach ($disco->files('temporal') as $archivo) {
            if ($disco->lastModified($archivo) < $limite) {
                $disco->delete($archivo);
            }
        }
    }

    private function marcar(Pista $pista, bool $enServer): void
    {
        if ($pista->en_server !== $enServer) {
            $pista->forceFill(['en_server' => $enServer])->save();
        }
    }
}
