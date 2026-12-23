<?php

namespace App\Http\Controllers\Admin;

use App\Catalogo\AgregarPista;
use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subir un CD: la pantalla arrastra todos los MP3 y los manda de a uno.
 *
 * Lo sube el superadmin o el admin de un Centro. Un álbum nuevo se habilita
 * solo en todos los Centros (AgregarPista). Si el admin de un Centro sube a un
 * álbum que ya existía, se suma a su Centro: si no, no lo vería ni él.
 */
class SubirController extends Controller
{
    /** 256 MB, en KB. Ningún MP3 de un CD se le acerca; es un tope contra errores. */
    private const TAMANIO_MAXIMO_KB = 262144;

    public function index(): Response
    {
        return Inertia::render('admin/Subir', [
            'tamanioMaximoMb' => intdiv(self::TAMANIO_MAXIMO_KB, 1024),
        ]);
    }

    public function store(Request $request, AgregarPista $agregar): JsonResponse
    {
        $datos = $request->validate([
            'archivo' => ['required', 'file', 'extensions:mp3', 'max:'.self::TAMANIO_MAXIMO_KB],
            'lote' => ['nullable', 'uuid'],
        ], [
            'archivo.extensions' => 'Sólo se pueden subir archivos .mp3.',
            'archivo.max' => 'El archivo es demasiado grande.',
            'archivo.uploaded' => 'El archivo no llegó entero al servidor.',
        ]);

        /** @var User $admin */
        $admin = $request->user();

        @set_time_limit(300);

        ['estado' => $estado, 'album' => $album, 'pista' => $pista] = $agregar(
            $request->file('archivo'),
            $admin,
            $datos['lote'] ?? null,
        );

        if (! $admin->esSuperadmin() && $admin->lugarActual !== null) {
            $album->lugares()->syncWithoutDetaching([$admin->lugarActual->id]);
        }

        if ($estado === 'agregada') {
            $this->anotarLaSubida($admin, $album);
        }

        return response()->json([
            'estado' => $estado,
            'album' => [
                'id' => $album->id,
                'titulo' => $album->titulo,
                'interprete' => $album->interprete,
                'portada' => $album->urlPortada(),
                'revisar' => $album->revisar,
            ],
            'pista' => [
                'id' => $pista->id,
                'titulo' => $pista->titulo,
                'numero' => $pista->numero,
            ],
        ], $estado === 'agregada' ? 201 : 200);
    }

    /**
     * Una línea por álbum y por tanda, que va contando («Subió 12 temas»), en
     * vez de una por archivo: un CD son quince.
     */
    private function anotarLaSubida(User $admin, Album $album): void
    {
        $linea = Actividad::query()
            ->where('user_id', $admin->id)
            ->where('sujeto_tipo', 'album')
            ->where('sujeto_id', $album->id)
            ->where('descripcion', 'like', 'Subió % tema%')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->latest('id')
            ->first();

        if ($linea === null) {
            Actividad::registrar($admin, $album, 'Subió 1 tema');

            return;
        }

        $n = (int) preg_replace('/\D/', '', $linea->descripcion) + 1;
        $linea->update(['descripcion' => "Subió {$n} temas"]);
    }
}
