import { ref } from 'vue';

/**
 * Un solo diálogo «Nueva playlist» para toda la app (vive en el layout): lo
 * abren la barra lateral y el menú «Agregar a playlist» de cada tema, sin que
 * cada fila de una tabla tenga el suyo.
 */
const abierta = ref(false);
const pistas = ref<number[]>([]);

function abrir(conPistas: number[] = []): void {
    pistas.value = conPistas;
    abierta.value = true;
}

export function useNuevaPlaylist() {
    return { abierta, pistas, abrir };
}
