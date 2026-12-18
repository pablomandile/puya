import { ref } from 'vue';

/**
 * Un solo diálogo «Nueva playlist» / «Nueva carpeta» para toda la app (vive en
 * el layout): lo abren la barra lateral, el menú «Agregar a playlist» de cada
 * tema y la página de una carpeta («Nueva playlist adentro»), sin que cada
 * fila de una tabla tenga el suyo.
 */
const abierta = ref(false);
const pistas = ref<number[]>([]);
const esCarpeta = ref(false);
/** Si la playlist nace adentro de una carpeta. */
const carpeta = ref<{ id: number; nombre: string } | null>(null);

function abrir(conPistas: number[] = []): void {
    pistas.value = conPistas;
    esCarpeta.value = false;
    carpeta.value = null;
    abierta.value = true;
}

function abrirCarpeta(): void {
    pistas.value = [];
    esCarpeta.value = true;
    carpeta.value = null;
    abierta.value = true;
}

function abrirEnCarpeta(en: { id: number; nombre: string }): void {
    pistas.value = [];
    esCarpeta.value = false;
    carpeta.value = en;
    abierta.value = true;
}

export function useNuevaPlaylist() {
    return {
        abierta,
        pistas,
        esCarpeta,
        carpeta,
        abrir,
        abrirCarpeta,
        abrirEnCarpeta,
    };
}
