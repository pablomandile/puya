import { ref } from 'vue';
import type { ResumenPlaylist } from '@/types/catalogo';

/**
 * Arrastrar canciones o un álbum y soltarlos sobre una playlist (en la barra
 * lateral, o en la página de una playlist abierta). Antes de agregar, siempre
 * pregunta: el modal es uno solo, en el layout (ConfirmarAgregar).
 *
 * Es drag & drop nativo, con un tipo propio en el dataTransfer: así una
 * playlist sólo acepta temas, y no una playlist que se arrastra hacia un
 * script, un archivo o un link. Sólo en la compu: con el dedo no hay arrastre
 * nativo, y ahí está el menú «Agregar a playlist».
 */
const TIPO = 'application/x-puya-temas';

/**
 * Lo que se arrastra o se agrega: unos temas (en orden), un álbum entero, o
 * filas de una playlist (`items`), que se copian tal cual con sus pausas y
 * partes.
 */
export type CargaDeTemas =
    | {
          pistas: number[];
          /** Los títulos, para el modal. */
          titulos: string[];
      }
    | {
          items: number[];
          titulos: string[];
          /** Cuántas de esas filas son pausas (para «3 temas y 1 pausa»). */
          pausas: number;
      }
    | {
          album: number;
          titulo: string;
      };

const arrastrando = ref<CargaDeTemas | null>(null);

type Destino = Pick<ResumenPlaylist, 'id' | 'nombre'>;

/** El modal de confirmación: a qué playlist y qué. */
const pendiente = ref<{
    playlist: Destino;
    carga: CargaDeTemas;
    /** Si se agregaron (la barra de selección del celular sale del modo). */
    alTerminar?: () => void;
} | null>(null);

export const etiquetaDe = (c: CargaDeTemas): string =>
    'album' in c
        ? `💿 ${c.titulo}`
        : c.titulos.length === 1
          ? `♪ ${c.titulos[0]}`
          : `♪ ${c.titulos.length} temas`;

/**
 * La imagen que acompaña al puntero: un chip con el tema, «3 temas» o el
 * álbum, en lugar de la fila entera. El elemento tiene que estar en la página
 * cuando se llama a setDragImage; después ya no hace falta.
 */
function imagenDeArrastre(e: DragEvent, texto: string): void {
    const chip = document.createElement('div');
    chip.textContent = texto;
    chip.style.cssText =
        'position:fixed;top:-1000px;left:-1000px;max-width:280px;padding:4px 10px;' +
        'border-radius:9999px;font:500 13px system-ui,sans-serif;white-space:nowrap;' +
        'overflow:hidden;text-overflow:ellipsis;background:#1F1530;color:#fff;' +
        'box-shadow:0 4px 12px rgb(0 0 0 / .3)';
    document.body.appendChild(chip);
    e.dataTransfer?.setDragImage(chip, -12, -12);
    setTimeout(() => chip.remove(), 0);
}

function empezar(e: DragEvent, carga: CargaDeTemas): void {
    if (!e.dataTransfer) {
        return;
    }

    e.dataTransfer.setData(TIPO, JSON.stringify(carga));
    e.dataTransfer.effectAllowed = 'copy';
    imagenDeArrastre(e, etiquetaDe(carga));
    arrastrando.value = carga;
}

function terminar(): void {
    arrastrando.value = null;
}

/** Si lo que pasa por encima son temas (y no otra cosa). */
const traeTemas = (e: DragEvent): boolean =>
    e.dataTransfer?.types.includes(TIPO) ?? false;

/** Soltaron temas sobre una playlist: se pregunta antes de agregar. */
function soltar(e: DragEvent, playlist: Destino): void {
    let carga = arrastrando.value;

    try {
        carga = JSON.parse(e.dataTransfer?.getData(TIPO) || 'null') ?? carga;
    } catch {
        // Si no se puede leer, queda la del arrastre en curso.
    }

    arrastrando.value = null;

    if (carga) {
        pendiente.value = { playlist, carga };
    }
}

/** Lo mismo que soltar, sin arrastre: desde la barra de selección del celular. */
function pedirConfirmacion(
    playlist: Destino,
    carga: CargaDeTemas,
    alTerminar?: () => void,
): void {
    pendiente.value = { playlist, carga, alTerminar };
}

export function useArrastrarAPlaylist() {
    return {
        arrastrando,
        pendiente,
        empezar,
        terminar,
        traeTemas,
        soltar,
        pedirConfirmacion,
    };
}
