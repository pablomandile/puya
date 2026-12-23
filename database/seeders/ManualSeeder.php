<?php

namespace Database\Seeders;

use App\Backups\ArmarArchivo;
use App\Backups\Backups;
use App\Catalogo\AgregarPista;
use App\Lugares\Habilitar;
use App\Lugares\NormalizarLogo;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Fuente;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use App\Nube\ImportarCarpeta;
use App\Nube\LeerTagsDeLaNube;
use App\Scripts\CopiarPlaylist;
use getID3;
use getid3_writetags;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Los datos de ejemplo del manual de uso (resources/views/manual.blade.php).
 *
 * Todo es inventado: los CDs, las personas y los lugares. El manual es público,
 * así que en sus capturas no puede aparecer nada del catálogo de Tarpa.
 *
 * Corre sólo contra la base `puya_manual` y con los archivos en su propia
 * carpeta (PUYA_DISCO_LOCAL): lo lanza scripts/manual/datos.mjs, que además
 * pasa la contraseña de las cuentas en MANUAL_CLAVE (al azar en cada corrida).
 */
class ManualSeeder extends Seeder
{
    public const BASE = 'puya_manual';

    /** Las cuentas de ejemplo, por apodo: los scripts de Playwright entran con estos emails. */
    public const CUENTAS = [
        'admin' => 'ana@ejemplo.test',
        'editor' => 'lucia@ejemplo.test',
        'coordinador' => 'marcos@ejemplo.test',
        'pendiente' => 'julian@ejemplo.test',
        'sin-confirmar' => 'sofia@ejemplo.test',
    ];

    /**
     * Los CDs subidos a mano: título, intérprete, año, color de la carátula y temas
     * (título, compositor, segundos).
     *
     * @var list<array{titulo: string, interprete: string, anio: int, color: array{int, int, int}, temas: list<array{string, string, int}>}>
     */
    private const DISCOS = [
        [
            'titulo' => 'Cantos del amanecer', 'interprete' => 'Coro Ejemplo', 'anio' => 2019, 'color' => [176, 92, 64],
            'temas' => [
                ['Invocación', 'M. Ríos', 96], ['Canto de refugio', 'M. Ríos', 154], ['Oración de la mañana', 'A. Sosa', 128],
                ['Mantra de la compasión', 'M. Ríos', 172], ['Dedicación', 'A. Sosa', 88],
            ],
        ],
        [
            'titulo' => 'Oraciones para meditar', 'interprete' => 'Ensamble Sereno', 'anio' => 2021, 'color' => [52, 98, 140],
            'temas' => [
                ['Respiración', 'L. Paz', 120], ['Oración del corazón', 'L. Paz', 146], ['Silencio luminoso', 'J. Vera', 104],
                ['Plegaria por la paz', 'L. Paz', 162], ['Cierre', 'J. Vera', 75],
            ],
        ],
        [
            'titulo' => 'La rueda del tiempo', 'interprete' => 'Voces del Valle', 'anio' => 2016, 'color' => [96, 120, 62],
            'temas' => [
                ['Primera vuelta', 'R. Gil', 138], ['El río y la montaña', 'R. Gil', 150], ['Agradecimiento', 'C. Luna', 110],
                ['Última vuelta', 'R. Gil', 124],
            ],
        ],
        [
            'titulo' => 'Mantras para el camino', 'interprete' => 'Grupo Loto', 'anio' => 2023, 'color' => [128, 70, 132],
            'temas' => [
                ['Paso a paso', 'E. Mar', 100], ['Mantra del caminante', 'E. Mar', 140], ['Luz en el sendero', 'E. Mar', 118],
                ['Llegada', 'N. Sol', 92],
            ],
        ],
    ];

    /** El CD que queda «en la nube»: se importa de una carpeta local, como si fuera OneDrive. */
    private const DISCO_EN_LA_NUBE = [
        'titulo' => 'Canciones de la luna', 'interprete' => 'Dúo Nocturno', 'anio' => 2020, 'color' => [40, 52, 96],
        'temas' => [['Luna nueva', 'P. Río', 110], ['Cuarto creciente', 'P. Río', 132], ['Luna llena', 'P. Río', 148]],
    ];

    public function run(AgregarPista $agregar, Habilitar $habilitar, CopiarPlaylist $copiar, ImportarCarpeta $importar, LeerTagsDeLaNube $leer): void
    {
        if (DB::connection()->getDatabaseName() !== self::BASE) {
            throw new RuntimeException('El ManualSeeder corre sólo contra la base '.self::BASE.'.');
        }

        $clave = (string) config('puya.manual_clave');

        if (strlen($clave) < 12) {
            throw new RuntimeException('Falta MANUAL_CLAVE (la pasa scripts/manual/datos.mjs).');
        }

        // Con PUYA_DISCO_LOCAL el disco local apunta a storage/app/manual y no al de desarrollo.
        if (str_starts_with(Storage::disk('local')->path(''), storage_path('app/private'))) {
            throw new RuntimeException('Falta PUYA_DISCO_LOCAL: los MP3 de ejemplo no se mezclan con los de desarrollo.');
        }

        // Empieza de cero también en el disco.
        File::cleanDirectory(Storage::disk('local')->path(''));

        // Personas
        $ana = $this->persona('Ana Admin', 'admin', $clave, superadmin: true);
        $lucia = $this->persona('Lucía Editora', 'editor', $clave);
        $marcos = $this->persona('Marcos Coordinador', 'coordinador', $clave);
        $julian = $this->persona('Julián Pendiente', 'pendiente', $clave, estado: User::ESTADO_PENDIENTE);
        $this->persona('Sofía Nueva', 'sin-confirmar', $clave, estado: User::ESTADO_PENDIENTE, confirmada: false);

        // Lugares
        $centro = Lugar::query()->create(['nombre' => 'Centro Ejemplo', 'tipo' => Lugar::TIPO_CENTRO]);
        $norte = Lugar::query()->create(['nombre' => 'Anexo Norte', 'tipo' => Lugar::TIPO_ANEXO]);
        $sur = Lugar::query()->create(['nombre' => 'Anexo Sur', 'tipo' => Lugar::TIPO_ANEXO]);

        // Dos con logo y uno sin: así el manual muestra también el pin de siempre.
        $this->logo($centro, 'CE', [155, 61, 104]);
        $this->logo($norte, 'AN', [52, 98, 140]);

        // El rol es de cada lugar: Lucía edita en el Centro; en el Anexo es coordinadora.
        $lucia->lugares()->sync([$centro->id => ['rol' => User::ROL_EDITOR], $norte->id]);
        $marcos->lugares()->sync([$centro->id]);
        $julian->lugares()->sync([$sur->id]);

        // Los CDs subidos a mano, por el mismo camino que «Subir CD».
        $albums = [];

        foreach (self::DISCOS as $disco) {
            $albums[] = $this->subir($disco, $agregar, $ana);
        }

        [$amanecer, $oraciones, $rueda, $mantras] = $albums;

        // El CD de la nube: una carpeta local hace de OneDrive.
        $nube = $this->carpetaDeNube();
        $fuente = Fuente::query()->create(['nombre' => 'OneDrive de ejemplo', 'tipo' => Fuente::TIPO_LOCAL, 'ruta' => $nube]);
        $luna = $importar($fuente, self::DISCO_EN_LA_NUBE['titulo'], $ana)['album'];
        $leer($luna, $luna->pistas()->get());
        $luna->refresh();

        // Qué se ve en cada lugar.
        $habilitar->album($amanecer, [$centro->id, $norte->id]);
        $habilitar->album($oraciones, [$centro->id]);
        $habilitar->album($rueda, [$norte->id]);
        $habilitar->album($mantras, [$centro->id, $norte->id, $sur->id]);
        $habilitar->album($luna, [$centro->id]);

        // La playlist de la ceremonia, con pausas y notas.
        $ceremonia = Playlist::query()->create([
            'user_id' => $ana->id,
            'nombre' => 'Ceremonia del domingo',
            'descripcion' => 'El orden de los cantos para la ceremonia de los domingos.',
        ]);
        $this->items($ceremonia, [
            $this->tema($amanecer, 1),
            [30, 'Tiempo para acomodar el micrófono'],
            $this->tema($amanecer, 2),
            $this->tema($oraciones, 2),
            [60, 'Silencio antes de la dedicación'],
            $this->tema($mantras, 2),
            $this->tema($amanecer, 5),
        ]);
        // Un tema cortado en dos, con una pausa en el medio.
        $cortado = $ceremonia->items()->where('pista_id', $this->tema($oraciones, 2)->id)->firstOrFail();
        $ceremonia->dividir($cortado, intdiv((int) $cortado->pista?->duracion_seg, 2));
        $ceremonia->agregarPausa(20, $cortado, 'Respiración en silencio');
        $habilitar->playlist($ceremonia, [$centro->id]);

        // Una playlist privada de Marcos: sólo la ven él y los admins.
        $practica = Playlist::query()->create(['user_id' => $marcos->id, 'nombre' => 'Mi práctica de la semana']);
        $this->items($practica, [$this->tema($amanecer, 3), $this->tema($oraciones, 1), $this->tema($oraciones, 3)]);

        // Otra habilitada en los anexos, para que la lista no quede sola.
        $tarde = Playlist::query()->create(['user_id' => $lucia->id, 'nombre' => 'Meditación de la tarde']);
        $this->items($tarde, [$this->tema($mantras, 1), [45, null], $this->tema($mantras, 3), $this->tema($amanecer, 4)]);
        $habilitar->playlist($tarde, [$centro->id, $norte->id]);

        // Una carpeta con sus sesiones: se habilita la carpeta, no cada sesión.
        $retiro = Carpeta::query()->create(['user_id' => $lucia->id, 'nombre' => 'Retiro de ejemplo']);
        $sesion1 = Playlist::query()->create(['user_id' => $lucia->id, 'nombre' => 'Sesión 1', 'carpeta_id' => $retiro->id]);
        $this->items($sesion1, [$this->tema($amanecer, 1), [120, 'Respiración'], $this->tema($mantras, 1)]);
        // Un grupo, la apertura de cada sesión, que se inserta (copiado) en otras.
        $apertura = Playlist::query()->create(['user_id' => $lucia->id, 'nombre' => 'Apertura del retiro', 'es_grupo' => true]);
        $this->items($apertura, [[15, 'Campana de inicio'], $this->tema($mantras, 1)]);
        $habilitar->playlist($apertura, [$centro->id]);

        // La sesión 2 arranca con la apertura: un bloque, y después sus temas.
        $sesion2 = Playlist::query()->create(['user_id' => $lucia->id, 'nombre' => 'Sesión 2', 'carpeta_id' => $retiro->id]);
        $sesion2->insertarGrupo($apertura);
        $this->items($sesion2, [$this->tema($oraciones, 1), $this->tema($amanecer, 3), $this->tema($mantras, 2)], 3);
        $habilitar->carpeta($retiro, [$centro->id]);

        // El script de la ceremonia, con comentarios y notas.
        $guion = Script::query()->create([
            'user_id' => $ana->id,
            'nombre' => 'Guion de la ceremonia del domingo',
            'notas_inicio' => 'Llegar media hora antes para probar el sonido. Bajar las luces al empezar.',
            'notas_fin' => 'Al terminar, agradecer a quienes ayudaron con el salón.',
        ]);
        $copiar($guion, $ceremonia);

        $comentarios = [
            'Invocación' => 'Entra el coordinador; esperar a que todos estén sentados.',
            'Canto de refugio' => 'Se canta de pie.',
            'Oración del corazón' => 'Volumen bajo, que se escuche la voz de la sala.',
            'Mantra del caminante' => 'Repetir dos veces si la sala sigue cantando.',
        ];

        foreach ($guion->lineas()->get() as $linea) {
            if (isset($comentarios[$linea->titulo])) {
                $linea->update(['comentario' => $comentarios[$linea->titulo]]);
            }
        }

        $habilitar->script($guion, [$centro->id]);

        /*
         * Al final, después de habilitar la playlist y el script (que habilitan en
         * cascada los CDs de sus temas), «alguien» le suma a la playlist un tema de
         * un CD que el Centro no ve: a Marcos le aparece en gris, y a Ana el aviso
         * de los álbumes que faltan.
         */
        $this->items($ceremonia, [$this->tema($rueda, 3)], desde: 8);

        // Marcos destildó un tema para él (el tilde es de cada oyente).
        $marcos->desmarcados()->attach($ceremonia->items()->where('posicion', 4)->value('id'), ['created_at' => now()]);

        $this->backup($lucia);
    }

    /**
     * Un backup automático de hace tres días, para Administración → Backups.
     * Las capturas no cambian nada, así que el backup trae las diferencias que
     * se ven al restaurar: ese día la ceremonia se llamaba distinto, y había
     * una playlist de Lucía que después se borró.
     */
    private function backup(User $lucia): void
    {
        $cuando = now()->subDays(3)->setTime(7, 23);
        $datos = app(ArmarArchivo::class)->todo(Backups::AUTOMATICO);
        $datos['creado'] = $cuando->toIso8601ZuluString();

        $tarde = [];
        foreach ($datos['playlists'] as $i => $p) {
            if ($p['nombre'] === 'Ceremonia del domingo') {
                $datos['playlists'][$i]['nombre'] = 'Ceremonia de los domingos';
                array_pop($datos['playlists'][$i]['items']);
            }
            if ($p['nombre'] === 'Meditación de la tarde') {
                $tarde = $p;
            }
        }

        $items = [];
        foreach ($tarde['items'] as $n => $item) {
            $items[] = [...$item, 'id' => 90000 + $n, 'bloque_id' => null];
        }

        $datos['playlists'][] = [
            ...$tarde,
            'id' => 9001,
            'nombre' => 'Ensayo de cantos',
            'user_id' => $lucia->id,
            'carpeta_id' => null,
            'lugares' => [],
            'bloques' => [],
            'desmarcados' => [],
            'items' => $items,
        ];
        $datos['resumen']['playlists']++;

        Storage::disk('local')->put(
            Backups::CARPETA.'/backup-'.$cuando->format('Ymd-His').'.json',
            (string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        );
    }

    private function persona(string $nombre, string $apodo, string $clave, string $estado = User::ESTADO_APROBADO, bool $confirmada = true, bool $superadmin = false): User
    {
        $usuario = User::query()->create([
            'name' => $nombre,
            'email' => self::CUENTAS[$apodo],
            'password' => Hash::make($clave),
            'estado' => $estado,
        ]);
        $usuario->forceFill(['email_verified_at' => $confirmada ? now() : null, 'superadmin' => $superadmin])->save();

        return $usuario;
    }

    /**
     * @param  array{titulo: string, interprete: string, anio: int, color: array{int, int, int}, temas: list<array{string, string, int}>}  $disco
     */
    private function subir(array $disco, AgregarPista $agregar, User $admin): Album
    {
        $portada = $this->portada($disco['titulo'], $disco['interprete'], $disco['color']);
        $album = null;

        foreach ($disco['temas'] as $i => [$titulo, $compositor, $segundos]) {
            $nombre = sprintf('%02d - %s.mp3', $i + 1, $titulo);
            $ruta = $this->mp3(sys_get_temp_dir().'/'.Str::ulid().'.mp3', $disco, $i, $titulo, $compositor, $segundos, $portada);
            $album = $agregar(new UploadedFile($ruta, $nombre, 'audio/mpeg', null, test: true), $admin)['album'];
            @unlink($ruta);
        }

        return $album ?? throw new RuntimeException('Un disco sin temas.');
    }

    /** La carpeta que hace de nube, con el CD de la luna adentro y otro sin importar. */
    private function carpetaDeNube(): string
    {
        $raiz = Storage::disk('local')->path('nube-de-ejemplo');
        $disco = self::DISCO_EN_LA_NUBE;
        $portada = $this->portada($disco['titulo'], $disco['interprete'], $disco['color']);

        File::ensureDirectoryExists("{$raiz}/{$disco['titulo']}");
        File::ensureDirectoryExists("{$raiz}/Grabaciones del retiro 2025");

        foreach ($disco['temas'] as $i => [$titulo, $compositor, $segundos]) {
            $this->mp3(sprintf('%s/%s/%02d - %s.mp3', $raiz, $disco['titulo'], $i + 1, $titulo), $disco, $i, $titulo, $compositor, $segundos, $portada);
        }

        $this->mp3("{$raiz}/Grabaciones del retiro 2025/01 - Bienvenida.mp3", ['titulo' => 'Grabaciones del retiro 2025', 'interprete' => 'Coro Ejemplo', 'anio' => 2025, 'temas' => [[]]], 0, 'Bienvenida', 'M. Ríos', 60, $portada);

        return $raiz;
    }

    /**
     * Un MP3 de verdad, de silencio, con sus tags y la carátula (como Tests\Support\Mp3DePrueba).
     *
     * @param  array{titulo: string, interprete: string, anio: int, temas: list<mixed>}  $disco
     */
    private function mp3(string $ruta, array $disco, int $indice, string $titulo, string $compositor, int $segundos, string $portada): string
    {
        // Frames MPEG-1 Layer III de silencio: 128 kbps, unos 26 ms cada uno.
        file_put_contents($ruta, str_repeat("\xFF\xFB\x90\xC4".str_repeat("\x00", 413), (int) round($segundos / 0.026122)));

        class_exists(getID3::class);
        require_once base_path('vendor/james-heinrich/getid3/getid3/write.php');

        $escritor = new getid3_writetags;
        $escritor->filename = $ruta;
        $escritor->tagformats = ['id3v2.3'];
        $escritor->tag_encoding = 'UTF-8';
        $escritor->overwrite_tags = true;
        $escritor->tag_data = [
            'title' => [$titulo],
            'artist' => [$disco['interprete']],
            'band' => [$disco['interprete']],
            'album' => [$disco['titulo']],
            'year' => [(string) $disco['anio']],
            'genre' => ['Cantos devocionales'],
            'composer' => [$compositor],
            'track_number' => [($indice + 1).'/'.count($disco['temas'])],
            'attached_picture' => [['data' => $portada, 'picturetypeid' => 3, 'description' => 'Tapa', 'mime' => 'image/jpeg']],
        ];

        if (! $escritor->WriteTags()) {
            throw new RuntimeException('No se pudieron escribir los tags: '.implode('; ', $escritor->errors));
        }

        return $ruta;
    }

    /**
     * Un canal de color, más oscuro cuanto más abajo en la carátula ($t de 0 a 1).
     *
     * @return int<0, 255>
     */
    private function oscurecer(int $canal, float $t): int
    {
        return max(0, min(255, (int) ($canal * (1 - $t * 0.55))));
    }

    /**
     * Una carátula inventada: un degradé del color del disco, unos círculos que
     * recuerdan una flor y el título.
     *
     * @param  array{int, int, int}  $color
     */
    private function portada(string $titulo, string $interprete, array $color): string
    {
        $lado = 600;
        $img = imagecreatetruecolor($lado, $lado);
        [$r, $g, $b] = $color;

        for ($y = 0; $y < $lado; $y++) {
            $t = $y / $lado;
            $linea = (int) imagecolorallocate($img, $this->oscurecer($r, $t), $this->oscurecer($g, $t), $this->oscurecer($b, $t));
            imageline($img, 0, $y, $lado, $y, $linea);
        }

        imagealphablending($img, true);
        $petalo = (int) imagecolorallocatealpha($img, 255, 236, 200, 96);

        for ($i = 0; $i < 8; $i++) {
            $angulo = $i * M_PI / 4;
            imagefilledellipse($img, (int) (300 + cos($angulo) * 70), (int) (230 + sin($angulo) * 70), 150, 150, $petalo);
        }

        imagefilledellipse($img, 300, 230, 70, 70, (int) imagecolorallocatealpha($img, 255, 246, 220, 40));

        $blanco = (int) imagecolorallocate($img, 255, 255, 255);
        $suave = (int) imagecolorallocatealpha($img, 255, 255, 255, 40);
        $fuente = $this->fuente();

        if ($fuente !== null) {
            $this->centrado($img, $fuente, 38, 450, $titulo, $blanco);
            $this->centrado($img, $fuente, 22, 505, $interprete, $suave);
        } else {
            imagestring($img, 5, 40, 440, $titulo, $blanco);
            imagestring($img, 4, 40, 480, $interprete, $suave);
        }

        ob_start();
        imagejpeg($img, null, 88);

        return (string) ob_get_clean();
    }

    private function centrado(\GdImage $img, string $fuente, int $tamanio, int $y, string $texto, int $color): void
    {
        $caja = imagettfbbox($tamanio, 0, $fuente, $texto) ?: [0, 0, 0, 0, 0, 0, 0, 0];
        $ancho = $caja[2] - $caja[0];
        imagettftext($img, $tamanio, 0, (int) ((600 - $ancho) / 2), $y, $color, $fuente, $texto);
    }

    /**
     * Un logo inventado: un círculo de color con las iniciales, sobre fondo
     * transparente. Pasa por NormalizarLogo, como uno subido a mano.
     *
     * @param  array{int<0, 255>, int<0, 255>, int<0, 255>}  $color
     */
    private function logo(Lugar $lugar, string $iniciales, array $color): void
    {
        $img = imagecreatetruecolor(512, 512);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        imagefilledellipse($img, 256, 256, 500, 500, (int) imagecolorallocate($img, ...$color));

        $blanco = (int) imagecolorallocate($img, 255, 255, 255);
        $fuente = $this->fuente();

        if ($fuente !== null) {
            $caja = imagettfbbox(190, 0, $fuente, $iniciales) ?: [0, 0, 0, 0, 0, 0, 0, 0];
            imagettftext($img, 190, 0, (int) ((512 - ($caja[2] - $caja[0])) / 2), 352, $blanco, $fuente, $iniciales);
        } else {
            imagestring($img, 5, 240, 248, $iniciales, $blanco);
        }

        ob_start();
        imagepng($img);
        $png = app(NormalizarLogo::class)((string) ob_get_clean());

        if ($png !== null) {
            Storage::disk('local')->put("lugares/lugar-{$lugar->id}.png", $png);
            $lugar->forceFill(['logo' => "lugares/lugar-{$lugar->id}.png"])->save();
        }
    }

    /** Una tipografía del sistema para las carátulas; si no hay, se escribe con la de GD. */
    private function fuente(): ?string
    {
        foreach (['C:/Windows/Fonts/segoeuib.ttf', 'C:/Windows/Fonts/arialbd.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'] as $ruta) {
            if (is_file($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    private function tema(Album $album, int $numero): Pista
    {
        return $album->pistas()->where('numero', $numero)->firstOrFail();
    }

    /**
     * Los ítems de una playlist: un tema, o una pausa [segundos, nota].
     *
     * @param  list<Pista|array{int, string|null}>  $items
     */
    private function items(Playlist $playlist, array $items, int $desde = 1): void
    {
        foreach ($items as $i => $item) {
            $playlist->items()->create($item instanceof Pista
                ? ['pista_id' => $item->id, 'posicion' => $desde + $i]
                : ['pista_id' => null, 'pausa_seg' => $item[0], 'pausa_nota' => $item[1], 'posicion' => $desde + $i]);
        }
    }
}
