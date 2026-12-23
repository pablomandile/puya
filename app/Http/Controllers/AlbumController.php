<?php

namespace App\Http\Controllers;

use App\Catalogo\NormalizarImagen;
use App\Lugares\LugaresDeItem;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Pista;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AlbumController extends Controller
{
    public function show(Request $request, Album $album): Response
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($album->esVisiblePara($usuario));

        $album->load(['pistas', 'fuente']);

        // Se le pregunta al disco una vez por pista: es lo que dice la verdad.
        $enServer = $album->pistas->mapWithKeys(fn (Pista $p) => [$p->id => $p->estaEnElServer()]);

        return Inertia::render('albums/Show', [
            'album' => [
                'id' => $album->id,
                'titulo' => $album->titulo,
                'interprete' => $album->interprete,
                'anio' => $album->anio,
                'genero' => $album->genero,
                'portada' => $album->urlPortada(),
                'portadaManual' => $album->portada_origen === Album::PORTADA_MANUAL,
                'revisar' => $album->revisar,
                'duracionTotal' => (int) $album->pistas->sum('duracion_seg'),
                'nube' => $album->fuente?->nombre,
                'sinLeer' => $album->pistas->whereNull('tags_leidos_en')->count(),
            ],
            'lugares' => fn () => LugaresDeItem::de($album, $usuario),
            'pistas' => $album->pistas->map(fn (Pista $p) => [
                'id' => $p->id,
                'titulo' => $p->titulo,
                'interprete' => $p->interprete,
                'compositor' => $p->compositor,
                'numero' => $p->numero,
                'disco' => $p->disco,
                'anio' => $p->anio,
                'genero' => $p->genero,
                'duracion' => $p->duracion_seg,
                'bitrate' => $p->bitrate,
                'tamanio' => $p->tamanio,
                'nombreOriginal' => $p->nombre_original,
                // `_album` es para armar el álbum al importar; no es un tag del MP3.
                'tags' => Arr::except($p->tags ?? [], ['_album']),
                'editada' => $p->tags_editados_en !== null,
                'enServer' => $enServer[$p->id],
                'enNube' => $p->en_nube,
                'leida' => $p->tags_leidos_en !== null,
            ]),
        ]);
    }

    public function update(Request $request, Album $album): RedirectResponse
    {
        // El admin de un Centro edita lo que se ve en su Centro; el superadmin, todo.
        $this->soloSiLoPuedeVer($album->esVisiblePara($this->usuario($request)));

        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'interprete' => ['nullable', 'string', 'max:255'],
            'anio' => ['nullable', 'integer', 'between:1800,2100'],
            'genero' => ['nullable', 'string', 'max:100'],
        ]);

        /*
         * La clave de un álbum de la nube es su carpeta, no su título: si
         * cambiara al renombrarlo, volver a importar la carpeta lo duplicaría.
         */
        if (! $album->esDeLaNube()) {
            $clave = Album::claveDe($datos['titulo'], $datos['interprete'] ?? null);

            // Dos álbumes con el mismo título e intérprete se confundirían al subir más pistas.
            if (Album::query()->where('clave', $clave)->whereKeyNot($album->id)->exists()) {
                return back()->withErrors(['titulo' => 'Ya hay otro álbum con ese título e intérprete.']);
            }

            $album->clave = $clave;
        }

        $album->fill($datos);
        // Si un admin lo guardó, ya lo miró.
        $album->revisar = false;
        $cambios = array_keys($album->getDirty());
        $album->save();

        $que = array_values(array_intersect_key(
            ['titulo' => 'el título', 'interprete' => 'el intérprete', 'anio' => 'el año', 'genero' => 'el género'],
            array_flip($cambios),
        ));
        if ($que !== []) {
            Actividad::registrar($this->usuario($request), $album, 'Corrigió '.self::enumerar($que));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Álbum actualizado.']);

        return back();
    }

    public function destroy(Request $request, Album $album): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($album->esVisiblePara($usuario));

        if (! $album->loPuedeBorrar($usuario)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => Album::SE_VE_EN_OTROS_LUGARES]);

            return back();
        }

        $titulo = $album->titulo;
        $deLaNube = $album->esDeLaNube();
        Actividad::registrar($usuario, $album, $deLaNube ? 'Lo quitó de la biblioteca (en la nube quedó)' : 'Borró el álbum');
        $album->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => $deLaNube
            ? "Se quitó «{$titulo}» de la biblioteca. En la nube quedó intacto."
            : "Se borró «{$titulo}»."]);

        return to_route('inicio');
    }

    /**
     * Borra del servidor las copias de lo que está en la nube. El álbum sigue en
     * la biblioteca y vuelve a traerse cuando alguien le da play.
     */
    public function liberar(Request $request, Album $album): RedirectResponse
    {
        $liberadas = 0;

        foreach ($album->pistas()->where('en_nube', true)->get() as $pista) {
            if ($pista->estaEnElServer()) {
                Storage::disk('local')->delete($pista->archivo);
                $liberadas++;
            }

            $pista->forceFill(['en_server' => false])->save();
        }

        if ($liberadas > 0) {
            Actividad::registrar($this->usuario($request), $album, "Liberó {$liberadas} ".($liberadas === 1 ? 'pista' : 'pistas').' del servidor');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $liberadas
            ? "Se liberaron {$liberadas} ".($liberadas === 1 ? 'pista' : 'pistas').' del servidor. Siguen en la nube.'
            : 'No había nada de este álbum en el servidor.']);

        return back();
    }

    /**
     * La carátula. Fuera del docroot como el audio: la biblioteca es privada.
     */
    /**
     * «el título», «el título y el año», «el título, el año y el género».
     *
     * @param  list<string>  $cosas
     */
    private static function enumerar(array $cosas): string
    {
        $ultima = array_pop($cosas);

        return $cosas === [] ? (string) $ultima : implode(', ', $cosas)." y {$ultima}";
    }

    public function portada(Request $request, Album $album): BinaryFileResponse
    {
        $this->soloSiLoPuedeVer($album->esVisiblePara($this->usuario($request)));

        abort_unless($album->portada && Storage::disk('local')->exists($album->portada), 404);

        return response()->file(Storage::disk('local')->path($album->portada), [
            'Content-Type' => 'image/jpeg',
            // La URL lleva ?v= con la fecha del álbum: se puede cachear fuerte.
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    /**
     * Cambiar la carátula a mano. Queda como «manual» y ninguna subida
     * posterior la pisa.
     */
    public function subirPortada(Request $request, Album $album, NormalizarImagen $normalizar): RedirectResponse
    {
        $this->soloSiLoPuedeVer($album->esVisiblePara($this->usuario($request)));

        $request->validate([
            'imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'imagen.image' => 'El archivo tiene que ser una imagen.',
            'imagen.mimes' => 'Tiene que ser un jpg, un png o un webp.',
            'imagen.max' => 'La imagen no puede pesar más de 8 MB.',
        ]);

        $archivo = $request->file('imagen');
        $jpg = $archivo instanceof UploadedFile
            ? $normalizar((string) file_get_contents((string) $archivo->getRealPath()))
            : null;

        if ($jpg === null) {
            return back()->withErrors(['imagen' => 'No pude leer esa imagen. Probá con otra.']);
        }

        $ruta = "portadas/album-{$album->id}.jpg";
        Storage::disk('local')->put($ruta, $jpg);

        $album->forceFill([
            'portada' => $ruta,
            'portada_origen' => Album::PORTADA_MANUAL,
        ]);
        // Aunque la ruta sea la misma, la fecha cambia el ?v= de la URL.
        $album->touch();
        Actividad::registrar($this->usuario($request), $album, 'Cambió la carátula');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Carátula actualizada.']);

        return back();
    }
}
