<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Pista;
use App\Nube\TraerPista;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * El audio y las descargas.
 *
 * Los MP3 viven FUERA del docroot: la biblioteca tiene derechos de la editorial
 * y no puede quedar colgando de una URL adivinable. Como no los sirve el
 * servidor web directo, el 206 / Partial Content se implementa acá; sin él el
 * audio suena pero no se puede adelantar (viene de dharmify, probado en este
 * mismo hosting).
 */
class AudioController extends Controller
{
    private const CHUNK = 262144; // 256 KB por vuelta

    /**
     * Para el reproductor. Si la pista está sólo en la nube contesta 202, no
     * 404: existe, sólo hay que traerla. El reproductor la pide con
     * pistas/{pista}/traer y vuelve a intentar.
     */
    public function audio(Request $request, Pista $pista): StreamedResponse|JsonResponse
    {
        $this->soloSiLoPuedeVer($pista->esEscuchablePara($this->usuario($request)));

        $archivo = $pista->archivoParaServir();

        if ($archivo === null) {
            return $pista->en_nube
                ? response()->json(['estado' => 'en_nube', 'mensaje' => 'Trayendo de la nube…'], 202)
                : response()->json(['estado' => 'no_disponible'], 404);
        }

        return $this->enviar($archivo);
    }

    /**
     * Descargar el MP3 (sólo admins). Si está sólo en la nube se trae a una
     * copia temporal, se manda y se borra: no queda en el servidor.
     */
    public function descargar(Pista $pista, TraerPista $traer): StreamedResponse|JsonResponse
    {
        $temporal = false;

        if (! $pista->estaEnElServer()) {
            $estado = $traer->temporal($pista);

            if ($estado !== TraerPista::LISTO) {
                return response()->json(['estado' => $estado], $estado === TraerPista::TRAYENDO ? 202 : 502);
            }

            $temporal = true;
        }

        $archivo = (string) $pista->archivoParaServir();

        return $this->enviar(
            $archivo,
            nombre: $pista->nombreParaDescargar(),
            alTerminar: $temporal ? fn () => $traer->borrarTemporal($pista) : null,
        );
    }

    /**
     * Prepara la copia temporal de una pista que está sólo en la nube, para
     * meterla en el ZIP del álbum (y, en el paso del modo sin conexión, para
     * guardarla en el dispositivo). La pantalla las pide de a una, así ninguna
     * request dura demasiado.
     */
    public function prepararTemporal(Pista $pista, TraerPista $traer): JsonResponse
    {
        $estado = $traer->temporal($pista);

        return response()->json(['estado' => $estado], match ($estado) {
            TraerPista::LISTO => 200,
            TraerPista::TRAYENDO => 202,
            TraerPista::NO_DISPONIBLE => 404,
            default => 502,
        });
    }

    public function borrarTemporal(Pista $pista, TraerPista $traer): JsonResponse
    {
        $traer->borrarTemporal($pista);

        return response()->json(['estado' => 'borrada']);
    }

    /**
     * El álbum entero en un ZIP (sólo admins). Las pistas que están sólo en la
     * nube tienen que tener su copia temporal preparada; se borran después de
     * mandar el ZIP.
     */
    public function descargarAlbum(Album $album, TraerPista $traer): BinaryFileResponse|JsonResponse
    {
        $pistas = $album->pistas()->get();
        $faltan = $pistas->filter(fn (Pista $p) => $p->archivoParaServir() === null);

        if ($faltan->isNotEmpty()) {
            return response()->json([
                'estado' => 'faltan_temporales',
                'pistas' => $faltan->pluck('id')->values(),
                'mensaje' => "Hay {$faltan->count()} pistas sólo en la nube: primero hay que traerlas.",
            ], 409);
        }

        @set_time_limit(600);

        $variosDiscos = $pistas->pluck('disco')->map(fn ($d) => $d ?? 1)->unique()->count() > 1;
        $zip = new ZipArchive;
        $ruta = tempnam(sys_get_temp_dir(), 'puya-zip');
        $zip->open($ruta, ZipArchive::OVERWRITE);
        $usados = [];

        foreach ($pistas as $pista) {
            $nombre = $pista->nombreParaDescargar($variosDiscos);

            // Dos pistas con el mismo número y título no pueden pisarse en el ZIP.
            $base = Str::beforeLast($nombre, '.mp3');
            for ($n = 2; isset($usados[$nombre]); $n++) {
                $nombre = "{$base} ({$n}).mp3";
            }
            $usados[$nombre] = true;

            $zip->addFile((string) $pista->archivoParaServir(), $nombre);
            // El MP3 ya está comprimido: guardarlo tal cual es igual de chico y mucho más rápido.
            $zip->setCompressionName($nombre, ZipArchive::CM_STORE);
        }

        /*
         * ZipArchive recién lee los archivos al cerrar. Si en el medio se borró
         * alguna copia (el barrido, otra descarga que terminó), se pide traer
         * de nuevo lo que falta en vez de contestar un 500.
         */
        if (! @$zip->close()) {
            @unlink((string) $ruta);
            $faltan = $pistas->filter(fn (Pista $p) => $p->archivoParaServir() === null);

            return response()->json([
                'estado' => 'faltan_temporales',
                'pistas' => $faltan->pluck('id')->values(),
                'mensaje' => 'Se perdió una copia mientras se armaba el ZIP: hay que traerla de nuevo.',
            ], 409);
        }

        foreach ($pistas as $pista) {
            if (! $pista->estaEnElServer()) {
                $traer->borrarTemporal($pista);
            }
        }

        $nombreZip = trim((string) preg_replace('~[\\\\/:*?"<>|\x00-\x1f]+~u', '-',
            ($album->interprete ? $album->interprete.' - ' : '').$album->titulo), ' .-') ?: 'album';

        return response()
            ->download($ruta, $nombreZip.'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * El 206 a mano. Dos detalles que se olvidan y duelen: apagar el buffering
     * (si PHP junta 25 MB antes de mandar, el reproductor tarda una eternidad en
     * arrancar) y cortar con connection_aborted() (si no, cada vez que alguien
     * cambia de pista queda un proceso leyendo el archivo entero al vacío).
     *
     * @param  (callable(): void)|null  $alTerminar
     */
    private function enviar(string $archivo, ?string $nombre = null, ?callable $alTerminar = null): StreamedResponse
    {
        $tamanio = (int) filesize($archivo);
        $inicio = 0;
        $fin = $tamanio - 1;
        $parcial = false;

        $rango = (string) request()->header('Range', '');

        if ($rango !== '' && preg_match('/bytes=(\d*)-(\d*)/i', $rango, $m)) {
            [$desde, $hasta] = [$m[1], $m[2]];

            if ($desde === '' && $hasta !== '') {
                $inicio = max(0, $tamanio - (int) $hasta); // "bytes=-500": los últimos 500
            } else {
                $inicio = (int) $desde;

                if ($hasta !== '') {
                    $fin = min((int) $hasta, $tamanio - 1);
                }
            }

            if ($inicio > $fin || $inicio >= $tamanio) {
                abort(416, headers: ['Content-Range' => "bytes */{$tamanio}"]);
            }

            $parcial = true;
        }

        $largo = $fin - $inicio + 1;

        $cabeceras = [
            'Content-Type' => 'audio/mpeg',
            'Accept-Ranges' => 'bytes',
            'Content-Length' => (string) $largo,
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($parcial) {
            $cabeceras['Content-Range'] = "bytes {$inicio}-{$fin}/{$tamanio}";
        }

        if ($nombre !== null) {
            $ascii = (string) preg_replace('/[^\x20-\x7e]/', '_', $nombre);
            $cabeceras['Content-Disposition'] = 'attachment; filename="'.str_replace('"', '', $ascii)
                .'"; filename*=UTF-8\'\''.rawurlencode($nombre);
        }

        return response()->stream(function () use ($archivo, $inicio, $largo, $alTerminar) {
            /*
             * Fuera los buffers de PHP, para que el audio salga a medida que se
             * lee. En los tests no: ahí el último buffer es el que captura la
             * respuesta para compararla, y cerrarlo mandaría el MP3 a la consola.
             */
            if (! app()->runningUnitTests()) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
            }

            @ini_set('zlib.output_compression', '0');
            @set_time_limit(0);

            $fh = @fopen($archivo, 'rb');

            // Entre el chequeo y esta apertura el archivo pudo desaparecer (lo
            // liberó un admin). Sin esto, el stream revienta.
            if ($fh === false) {
                return;
            }

            fseek($fh, $inicio);
            $restante = $largo;

            while ($restante > 0 && ! feof($fh)) {
                if (connection_aborted()) {
                    break;
                }

                $datos = fread($fh, max(1, (int) min(self::CHUNK, $restante)));

                if ($datos === false || $datos === '') {
                    break;
                }

                echo $datos;
                flush();
                $restante -= strlen($datos);
            }

            fclose($fh);

            if ($alTerminar !== null) {
                $alTerminar();
            }
        }, $parcial ? 206 : 200, $cabeceras);
    }
}
