import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ScriptController from '@/actions/App/Http/Controllers/ScriptController';

/**
 * Lo que comparten la barra lateral, la página de un script y la de una
 * playlist: el diálogo «Nuevo script» (uno solo, en el layout) y soltar una
 * playlist sobre un script.
 *
 * Arrastrar es con drag & drop nativo: la playlist viaja en el dataTransfer
 * con un tipo propio, así un script no acepta cualquier cosa que le suelten
 * (un archivo, un texto, un link).
 */
const TIPO = 'application/x-puya-playlist';

const nuevoAbierto = ref(false);
/** La playlist que se está arrastrando, para resaltar dónde se puede soltar. */
const arrastrando = ref<number | null>(null);

function empezarArrastre(e: DragEvent, playlistId: number): void {
    e.dataTransfer?.setData(TIPO, String(playlistId));
    e.dataTransfer!.effectAllowed = 'copy';
    arrastrando.value = playlistId;
}

function terminarArrastre(): void {
    arrastrando.value = null;
}

/** Si lo que pasa por encima es una playlist (y no otra cosa). */
const traePlaylist = (e: DragEvent): boolean =>
    e.dataTransfer?.types.includes(TIPO) ?? false;

/** Copia la playlist al final del script. Sólo se refresca lo que cambia. */
function agregarPlaylist(scriptId: number, playlistId: number): void {
    router.post(
        ScriptController.agregarPlaylist.url(scriptId),
        { playlist_id: playlistId },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['scripts', 'script', 'bloques'],
        },
    );
}

function soltar(e: DragEvent, scriptId: number): void {
    const id = Number(e.dataTransfer?.getData(TIPO));
    arrastrando.value = null;

    if (id > 0) {
        agregarPlaylist(scriptId, id);
    }
}

/** «Armar script» desde una playlist: nace con su nombre y su contenido. */
function armarDesdePlaylist(playlistId: number): void {
    router.post(ScriptController.store.url(), { playlist_id: playlistId });
}

export function useScripts() {
    return {
        nuevoAbierto,
        arrastrando,
        empezarArrastre,
        terminarArrastre,
        traePlaylist,
        soltar,
        agregarPlaylist,
        armarDesdePlaylist,
    };
}
