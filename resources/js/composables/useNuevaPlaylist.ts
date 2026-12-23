import { ref } from 'vue';

/**
 * Un solo diálogo «Nueva playlist» / «Nueva carpeta» para toda la app (vive en
 * el layout): lo abren la barra lateral, el menú «Agregar a playlist» de cada
 * tema y la página de una carpeta («Nueva playlist adentro»), sin que cada
 * fila de una tabla tenga el suyo.
 */
const abierta = ref(false);
const pistas = ref<number[]>([]);
/** Filas elegidas de otra playlist, que se copian tal cual (con pausas y partes). */
const items = ref<number[]>([]);
const pausas = ref(0);
const esCarpeta = ref(false);
/** Un grupo: una playlist para insertar en otras. */
const esGrupo = ref(false);
/** Si la playlist nace adentro de una carpeta. */
const carpeta = ref<{ id: number; nombre: string } | null>(null);

function abrir(
    conPistas: number[] = [],
    conItems: number[] = [],
    conPausas = 0,
    grupo = false,
): void {
    pistas.value = conPistas;
    items.value = conItems;
    pausas.value = conPausas;
    esCarpeta.value = false;
    esGrupo.value = grupo;
    carpeta.value = null;
    abierta.value = true;
}

function abrirCarpeta(): void {
    pistas.value = [];
    items.value = [];
    esCarpeta.value = true;
    esGrupo.value = false;
    carpeta.value = null;
    abierta.value = true;
}

function abrirEnCarpeta(en: { id: number; nombre: string }): void {
    pistas.value = [];
    items.value = [];
    esCarpeta.value = false;
    esGrupo.value = false;
    carpeta.value = en;
    abierta.value = true;
}

export function useNuevaPlaylist() {
    return {
        abierta,
        pistas,
        items,
        pausas,
        esCarpeta,
        esGrupo,
        carpeta,
        abrir,
        abrirCarpeta,
        abrirEnCarpeta,
    };
}
