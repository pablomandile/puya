<?php

namespace App\Nube\Lectores;

use App\Nube\ArchivoEnLaNube;
use App\Nube\RutaDeRclone;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Lee la nube con rclone (viene de dharmify, donde está probado contra
 * OneDrive en este mismo hosting).
 */
class LectorRclone implements LectorDeNube
{
    public function verificar(string $raiz): ?string
    {
        if (! RutaDeRclone::esValida($raiz)) {
            return 'La ruta tiene que ser un remoto de rclone, como onedrive:Tarpa.';
        }

        if (! $this->binario()) {
            return 'No encontré rclone. Configurá RCLONE_BIN en el .env o dejalo en bin/rclone.';
        }

        $proceso = $this->proceso(['lsjson', $raiz, '--max-depth', '1'], 60);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            // El error de rclone dice si falta autorizar, si la carpeta no existe
            // o si no hay red: es más útil que cualquier cosa que inventemos.
            return trim($proceso->getErrorOutput()) ?: 'rclone no pudo leer la carpeta.';
        }

        return null;
    }

    public function contenido(string $raiz, string $carpeta): array
    {
        return $this->lsjson($raiz, $carpeta, ['--max-depth', '1', '--no-modtime', '--no-mimetype']);
    }

    public function archivos(string $raiz, string $carpeta): array
    {
        return array_values(array_filter(
            $this->lsjson($raiz, $carpeta, ['--recursive', '--files-only', '--no-modtime', '--no-mimetype']),
            fn (ArchivoEnLaNube $a) => ! $a->esCarpeta,
        ));
    }

    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes, int $paralelo = 3): void
    {
        $pendientes = $rutas;

        /** @var array<string, Process> $corriendo */
        $corriendo = [];

        while ($pendientes !== [] || $corriendo !== []) {
            while ($pendientes !== [] && count($corriendo) < max(1, $paralelo)) {
                $ruta = array_shift($pendientes);

                // `cat --head`: sólo los primeros bytes, ahí están los tags y la carátula.
                $proceso = $this->proceso(['cat', '--head', (string) $bytes, $this->unir($raiz, $ruta)], 120);
                $proceso->start();
                $corriendo[$ruta] = $proceso;
            }

            foreach ($corriendo as $ruta => $proceso) {
                try {
                    // Con start() el vencimiento no se controla solo.
                    $proceso->checkTimeout();
                } catch (ProcessTimedOutException) {
                    unset($corriendo[$ruta]);
                    $alLlegar($ruta, null);

                    continue;
                }

                if ($proceso->isRunning()) {
                    continue;
                }

                unset($corriendo[$ruta]);
                $alLlegar($ruta, $proceso->isSuccessful() && $proceso->getOutput() !== '' ? $proceso->getOutput() : null);
            }

            if ($corriendo !== []) {
                usleep(50000);
            }
        }
    }

    public function traer(string $raiz, string $ruta, string $destino): bool
    {
        @mkdir(dirname($destino), 0775, true);

        // `copyto`: el nombre en el servidor lo decidimos nosotros.
        // `--no-traverse`: no listar la carpeta entera para copiar un archivo.
        $proceso = $this->proceso(['copyto', $this->unir($raiz, $ruta), $destino, '--no-traverse'], 1800);
        $proceso->run();

        return $proceso->isSuccessful() && is_file($destino);
    }

    /**
     * @param  list<string>  $opciones
     * @return list<ArchivoEnLaNube>
     */
    private function lsjson(string $raiz, string $carpeta, array $opciones): array
    {
        $base = trim($carpeta, '/');
        $proceso = $this->proceso(['lsjson', $this->unir($raiz, $base), ...$opciones], 300);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            throw new RuntimeException(trim($proceso->getErrorOutput()) ?: 'rclone no pudo listar la carpeta.');
        }

        $items = json_decode($proceso->getOutput(), true) ?: [];

        return array_values(array_map(fn (array $i) => new ArchivoEnLaNube(
            // lsjson da las rutas relativas a lo que se listó; se pasan a la raíz.
            ruta: ltrim($base.'/'.($i['Path'] ?? ''), '/'),
            nombre: (string) ($i['Name'] ?? ''),
            bytes: max(0, (int) ($i['Size'] ?? 0)),
            esCarpeta: (bool) ($i['IsDir'] ?? false),
        ), $items));
    }

    /**
     * @param  list<string>  $argumentos
     */
    private function proceso(array $argumentos, int $timeout): Process
    {
        return new Process(
            [(string) $this->binario(), ...$argumentos],
            /*
             * rclone está escrito en Go y arranca varios hilos por proceso; el
             * hosting limita los hilos de la cuenta entera. Con esto, tres
             * lecturas en paralelo no lo cruzan (medido en dharmify).
             */
            env: ['GOMAXPROCS' => '2'],
            timeout: $timeout,
        );
    }

    /** "onedrive:Tarpa" + "Disco 1/01.mp3", y también "onedrive:" a secas. */
    private function unir(string $raiz, string $ruta): string
    {
        /*
         * Todo lo que llega a rclone pasa por acá: ni una fila vieja de la base
         * ni una carpeta armada a mano pueden salir de la nube configurada.
         */
        if (! RutaDeRclone::esValida($raiz) || ! RutaDeRclone::carpetaValida($ruta)) {
            throw new InvalidArgumentException('Ruta de rclone no permitida.');
        }

        $ruta = trim($ruta, '/');

        if ($ruta === '') {
            return $raiz;
        }

        return str_ends_with($raiz, ':') ? $raiz.$ruta : rtrim($raiz, '/').'/'.$ruta;
    }

    private function binario(): ?string
    {
        $configurado = config('puya.rclone_bin');

        if (is_string($configurado) && $configurado !== '' && is_file($configurado)) {
            return $configurado;
        }

        foreach (['bin/rclone.exe', 'bin/rclone'] as $relativo) {
            if (is_file(base_path($relativo))) {
                return base_path($relativo);
            }
        }

        $enPath = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where rclone 2>NUL' : 'command -v rclone 2>/dev/null'));

        return $enPath !== '' ? explode("\n", $enPath)[0] : null;
    }
}
