<?php

namespace App\Backups;

use App\Models\Ajuste;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Los backups de toda la app: archivos JSON (de ArmarArchivo) en
 * storage/app/private/backups, fuera del alcance de la web. Se hacen solos
 * cada tantos días (siCorresponde(), desde el scheduler), a mano, o justo
 * antes de restaurar otro; se guardan los más recientes y el resto se borra.
 */
class Backups
{
    public const CARPETA = 'backups';

    /** El nombre de un archivo de backup. Lo valida también la ruta: nunca llega un «../». */
    public const PATRON = 'backup-\d{8}-\d{6}(?:-\d+)?\.json';

    public const AUTOMATICO = 'automatico';

    public const MANUAL = 'manual';

    public const ANTES_DE_RESTAURAR = 'antes-de-restaurar';

    public const SUBIDO = 'subido';

    public const PROGRAMA_POR_DEFECTO = ['activo' => true, 'cada_dias' => 10, 'guardar' => 10];

    public function __construct(private ArmarArchivo $armar) {}

    /** Hace uno ahora. Devuelve el nombre del archivo. */
    public function hacer(string $motivo): string
    {
        return $this->guardar($this->armar->todo($motivo));
    }

    /**
     * Guarda un backup que alguien subió (lo bajó antes de acá, o de otra
     * instalación). Queda con la fecha de hoy y su fecha original adentro.
     *
     * @param  array<string, mixed>  $datos  lo que devolvió Importar::leer()
     */
    public function guardarSubido(array $datos): string
    {
        $datos['original'] = $datos['creado'];
        $datos['creado'] = now()->toIso8601ZuluString();
        $datos['motivo'] = self::SUBIDO;

        return $this->guardar($datos);
    }

    /**
     * Los que hay, del más nuevo al más viejo.
     *
     * @return list<array{archivo: string, creado: string, original: string|null, motivo: string, tamanio: int, resumen: array<string, int>}>
     */
    public function listar(): array
    {
        $lista = [];

        foreach ($this->nombres() as $nombre) {
            $datos = json_decode((string) $this->disco()->get($this->ruta($nombre)), true);
            if (! is_array($datos)) {
                continue;
            }

            $lista[] = [
                'archivo' => $nombre,
                'creado' => (string) ($datos['creado'] ?? ''),
                'original' => isset($datos['original']) ? (string) $datos['original'] : null,
                'motivo' => (string) ($datos['motivo'] ?? self::MANUAL),
                'tamanio' => (int) $this->disco()->size($this->ruta($nombre)),
                'resumen' => array_map('intval', (array) ($datos['resumen'] ?? [])),
            ];
        }

        return $lista;
    }

    /**
     * El contenido de un backup. 404 si el nombre no es de un backup o no existe.
     *
     * @return array<string, mixed>
     */
    public function leer(string $nombre): array
    {
        abort_unless(self::esNombreValido($nombre) && $this->disco()->exists($this->ruta($nombre)), 404);

        return Importar::leer((string) $this->disco()->get($this->ruta($nombre)));
    }

    public function borrar(string $nombre): void
    {
        abort_unless(self::esNombreValido($nombre), 404);

        $this->disco()->delete($this->ruta($nombre));
    }

    /** La ruta completa en el disco, para descargarlo. */
    public function rutaAbsoluta(string $nombre): string
    {
        abort_unless(self::esNombreValido($nombre) && $this->disco()->exists($this->ruta($nombre)), 404);

        return $this->disco()->path($this->ruta($nombre));
    }

    public static function esNombreValido(string $nombre): bool
    {
        return preg_match('/\A'.self::PATRON.'\z/', $nombre) === 1;
    }

    /**
     * Cada cuánto, cuántos se guardan y si está prendido.
     *
     * @return array{activo: bool, cada_dias: int, guardar: int}
     */
    public function programa(): array
    {
        $guardado = Ajuste::leer('backups', []);
        $programa = [...self::PROGRAMA_POR_DEFECTO, ...(is_array($guardado) ? $guardado : [])];

        return [
            'activo' => (bool) $programa['activo'],
            'cada_dias' => max(1, (int) $programa['cada_dias']),
            'guardar' => max(1, (int) $programa['guardar']),
        ];
    }

    /** @param  array{activo: bool, cada_dias: int, guardar: int}  $programa */
    public function programar(array $programa): void
    {
        Ajuste::guardar('backups', $programa);
        $this->podar();
    }

    /** Cuándo se hizo el último automático. */
    public function ultimoAutomatico(): ?CarbonImmutable
    {
        foreach ($this->listar() as $b) {
            if ($b['motivo'] === self::AUTOMATICO && $b['creado'] !== '') {
                return CarbonImmutable::parse($b['creado']);
            }
        }

        return null;
    }

    /** El día que toca el próximo automático (hoy, si ya tocaba). Null si está apagado. */
    public function proximo(): ?CarbonImmutable
    {
        $programa = $this->programa();
        if (! $programa['activo']) {
            return null;
        }

        $ultimo = $this->ultimoAutomatico();
        $hoy = CarbonImmutable::today();

        if ($ultimo === null) {
            return $hoy;
        }

        $toca = $ultimo->startOfDay()->addDays($programa['cada_dias']);

        return $toca->lessThan($hoy) ? $hoy : $toca;
    }

    /**
     * Lo llama el scheduler una vez por día: hace el automático si está
     * prendido y ya pasaron los días. Devuelve el archivo, o null si no tocaba.
     */
    public function siCorresponde(): ?string
    {
        $proximo = $this->proximo();

        if ($proximo === null || $proximo->greaterThan(CarbonImmutable::today())) {
            return null;
        }

        return $this->hacer(self::AUTOMATICO);
    }

    /** @param  array<string, mixed>  $datos */
    private function guardar(array $datos): string
    {
        $base = 'backup-'.now()->format('Ymd-His');
        $nombre = "{$base}.json";
        for ($n = 2; $this->disco()->exists($this->ruta($nombre)); $n++) {
            $nombre = "{$base}-{$n}.json";
        }

        $this->disco()->put($this->ruta($nombre), (string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->podar();

        return $nombre;
    }

    /** Deja sólo los más recientes. */
    private function podar(): void
    {
        $sobran = array_slice($this->nombres(), $this->programa()['guardar']);

        foreach ($sobran as $nombre) {
            $this->disco()->delete($this->ruta($nombre));
        }
    }

    /**
     * Los nombres de los backups, del más nuevo al más viejo (el nombre lleva
     * la fecha, así que ordenarlo es ordenar por fecha).
     *
     * @return list<string>
     */
    private function nombres(): array
    {
        $nombres = array_values(array_filter(
            array_map('basename', $this->disco()->files(self::CARPETA)),
            fn (string $n) => self::esNombreValido($n),
        ));

        usort($nombres, fn (string $a, string $b) => strnatcmp(basename($b, '.json'), basename($a, '.json')));

        return $nombres;
    }

    private function ruta(string $nombre): string
    {
        return self::CARPETA.'/'.$nombre;
    }

    private function disco(): Filesystem
    {
        return Storage::disk('local');
    }
}
