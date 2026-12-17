import { onBeforeUnmount, onMounted, reactive } from 'vue';
import type { Ref } from 'vue';

/**
 * Elegir varias filas de una lista, como en un reproductor de escritorio:
 * clic elige una, Ctrl/Cmd + clic suma o saca, Shift + clic elige un rango.
 * Escape, o un clic fuera de la lista, la borra.
 *
 * Sólo con mouse: en una pantalla táctil, tocar una fila la reproduce.
 *
 * La selección es por id, así las filas que llegan después (el scroll
 * infinito de Canciones) no la desarman.
 */
export const conMouse = () =>
    typeof window !== 'undefined' &&
    window.matchMedia('(hover: hover)').matches;

/** Un clic en un botón, un link o un checkbox de la fila no la elige. */
const esDeUnControl = (e: MouseEvent) =>
    !!(e.target as HTMLElement).closest('a, button, input, label, textarea');

export function useSeleccion<T extends { id: number; titulo: string }>(
    filas: () => T[],
    contenedor: Ref<HTMLElement | null>,
) {
    const elegidas = reactive(new Set<number>());
    /** La última fila tocada: desde ahí va el rango de Shift + clic. */
    let ancla: number | null = null;

    const estaElegida = (id: number) => elegidas.has(id);

    function limpiar(): void {
        elegidas.clear();
        ancla = null;
    }

    function clic(e: MouseEvent, fila: T): void {
        if (!conMouse() || esDeUnControl(e)) {
            return;
        }

        const lista = filas();

        if (e.shiftKey && ancla !== null) {
            const desde = lista.findIndex((f) => f.id === ancla);
            const hasta = lista.findIndex((f) => f.id === fila.id);

            if (desde >= 0 && hasta >= 0) {
                if (!(e.ctrlKey || e.metaKey)) {
                    elegidas.clear();
                }

                const [a, b] = desde < hasta ? [desde, hasta] : [hasta, desde];
                lista.slice(a, b + 1).forEach((f) => elegidas.add(f.id));

                return;
            }
        }

        if (e.ctrlKey || e.metaKey) {
            if (elegidas.has(fila.id)) {
                elegidas.delete(fila.id);
            } else {
                elegidas.add(fila.id);
            }
        } else {
            elegidas.clear();
            elegidas.add(fila.id);
        }

        ancla = fila.id;
    }

    /**
     * Lo que se lleva al arrastrar (o al «Agregar a playlist») desde esta
     * fila: si es parte de la selección, toda la selección en el orden de la
     * lista; si no, sólo ella, que pasa a ser la selección.
     */
    function lasDe(fila: T): T[] {
        if (elegidas.has(fila.id) && elegidas.size > 1) {
            return filas().filter((f) => elegidas.has(f.id));
        }

        return [fila];
    }

    function alArrastrar(fila: T): T[] {
        if (!elegidas.has(fila.id)) {
            elegidas.clear();
            elegidas.add(fila.id);
            ancla = fila.id;
        }

        return lasDe(fila);
    }

    const alTeclear = (e: KeyboardEvent) => {
        if (e.key === 'Escape' && elegidas.size) {
            limpiar();
        }
    };

    const alTocarAfuera = (e: MouseEvent) => {
        const el = contenedor.value;
        const destino = e.target as HTMLElement;

        // Los menús y diálogos se abren fuera de la lista (en un portal):
        // usarlos no tiene que borrar la selección.
        if (
            el &&
            !el.contains(destino) &&
            !destino.closest('[role="menu"], [role="dialog"]')
        ) {
            limpiar();
        }
    };

    onMounted(() => {
        window.addEventListener('keydown', alTeclear);
        window.addEventListener('mousedown', alTocarAfuera);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', alTeclear);
        window.removeEventListener('mousedown', alTocarAfuera);
    });

    return {
        elegidas,
        estaElegida,
        clic,
        lasDe,
        alArrastrar,
        limpiar,
    };
}
