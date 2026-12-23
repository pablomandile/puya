import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import type { Ref } from 'vue';

/**
 * Elegir varias filas de una lista.
 *
 * En la compu, como en un reproductor de escritorio: clic elige una,
 * Ctrl/Cmd + clic suma o saca, Shift + clic elige un rango. Escape, o un clic
 * fuera de la lista, la borra.
 *
 * Con el dedo, como en las apps de fotos: mantener apretada una fila entra en
 * el modo selección (`enModo`); ahí tocar suma o saca filas en lugar de
 * reproducirlas, y abajo aparece la barra con «Agregar a playlist». Sin el
 * modo, tocar una fila la reproduce, como siempre.
 *
 * La selección es por id, así las filas que llegan después (el scroll
 * infinito de Canciones) no la desarman.
 */
export const conMouse = () =>
    typeof window !== 'undefined' &&
    window.matchMedia('(hover: hover)').matches;

/**
 * Un clic en un botón, un link, un checkbox o la manija para reordenar no
 * elige la fila (ni mantenerlos apretados entra en el modo selección).
 */
const esDeUnControl = (e: Event) =>
    !!(e.target as HTMLElement).closest(
        'a, button, input, label, textarea, [data-manija]',
    );

/** Cuánto hay que mantener apretado para entrar en el modo selección. */
const MANTENER_MS = 500;

/** Si el dedo se mueve más que esto, está desplazando la lista. */
const TOLERANCIA_PX = 10;

export function useSeleccion<T extends { id: number; titulo: string }>(
    filas: () => T[],
    contenedor: Ref<HTMLElement | null>,
) {
    const elegidas = reactive(new Set<number>());
    /** La última fila tocada: desde ahí va el rango de Shift + clic. */
    let ancla: number | null = null;

    /** El modo selección del celular. */
    const enModo = ref(false);

    const estaElegida = (id: number) => elegidas.has(id);

    function limpiar(): void {
        elegidas.clear();
        ancla = null;
    }

    function salir(): void {
        enModo.value = false;
        limpiar();
    }

    function elegirTodas(): void {
        filas().forEach((f) => elegidas.add(f.id));
    }

    /**
     * Elige varias de una vez (las de un bloque): con Ctrl/Cmd, o en el modo
     * selección, se suman; si no, pasan a ser la selección.
     */
    function elegirVarias(e: MouseEvent, ids: number[]): void {
        if (!(enModo.value || e.ctrlKey || e.metaKey)) {
            elegidas.clear();
        }

        ids.forEach((id) => elegidas.add(id));
        ancla = ids.at(-1) ?? ancla;
    }

    /* ---------- Mantener apretado (con el dedo) ---------- */

    let temporizador: ReturnType<typeof setTimeout> | undefined;
    let inicio: { x: number; y: number } | null = null;
    /** Al soltar después de mantener apretado llega un clic: no es un toque. */
    let descartarClic = false;
    /** Si el último toque fue con el dedo (para el menú contextual). */
    let ultimoConDedo = false;

    function cancelarApretar(): void {
        clearTimeout(temporizador);
        temporizador = undefined;
        inicio = null;
    }

    function alApretar(e: PointerEvent, fila: T): void {
        ultimoConDedo = e.pointerType === 'touch';
        descartarClic = false;

        if (!ultimoConDedo || enModo.value || esDeUnControl(e)) {
            return;
        }

        cancelarApretar();
        inicio = { x: e.clientX, y: e.clientY };

        temporizador = setTimeout(() => {
            cancelarApretar();
            navigator.vibrate?.(15);
            enModo.value = true;
            elegidas.clear();
            elegidas.add(fila.id);
            ancla = fila.id;
            descartarClic = true;
        }, MANTENER_MS);
    }

    const alMover = (e: PointerEvent) => {
        if (
            inicio &&
            Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y) >
                TOLERANCIA_PX
        ) {
            cancelarApretar();
        }
    };

    /** Con el dedo, mantener apretado no abre el menú del sistema. */
    function alMenu(e: Event): void {
        if (ultimoConDedo) {
            e.preventDefault();
        }
    }

    /* ---------- Clic ---------- */

    /**
     * Devuelve `true` si el clic fue para elegir (y entonces la fila no se
     * reproduce): `seleccion.clic($event, p) || tocarFila(...)`.
     */
    function clic(e: MouseEvent, fila: T): boolean {
        if (descartarClic) {
            descartarClic = false;

            return true;
        }

        if (enModo.value) {
            if (esDeUnControl(e)) {
                return true;
            }

            if (elegidas.has(fila.id)) {
                elegidas.delete(fila.id);
            } else {
                elegidas.add(fila.id);
            }

            if (!elegidas.size) {
                salir();
            }

            return true;
        }

        if (!conMouse() || esDeUnControl(e)) {
            return false;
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

                return false;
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

        return false;
    }

    /** Las elegidas, en el orden de la lista. */
    const enOrden = (): T[] => filas().filter((f) => elegidas.has(f.id));

    /**
     * Lo que se lleva al arrastrar (o al «Agregar a playlist») desde esta
     * fila: si es parte de la selección, toda la selección en el orden de la
     * lista; si no, sólo ella, que pasa a ser la selección.
     */
    function lasDe(fila: T): T[] {
        if (elegidas.has(fila.id) && elegidas.size > 1) {
            return enOrden();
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
        if (e.key === 'Escape' && (elegidas.size || enModo.value)) {
            salir();
        }
    };

    const alTocarAfuera = (e: MouseEvent) => {
        // El celular también manda mousedown al tocar: en el modo selección
        // un toque de más al desplazarse no tiene que borrarla.
        if (enModo.value) {
            return;
        }

        const el = contenedor.value;
        const destino = e.target as HTMLElement;

        // Los menús, los diálogos y la barra de selección están fuera de la
        // lista (en un portal): usarlos no tiene que borrar la selección.
        if (
            el &&
            !el.contains(destino) &&
            !destino.closest('[role="menu"], [role="dialog"], [role="toolbar"]')
        ) {
            limpiar();
        }
    };

    onMounted(() => {
        window.addEventListener('keydown', alTeclear);
        window.addEventListener('mousedown', alTocarAfuera);
        window.addEventListener('pointermove', alMover, { passive: true });
        window.addEventListener('pointerup', cancelarApretar);
        window.addEventListener('pointercancel', cancelarApretar);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('keydown', alTeclear);
        window.removeEventListener('mousedown', alTocarAfuera);
        window.removeEventListener('pointermove', alMover);
        window.removeEventListener('pointerup', cancelarApretar);
        window.removeEventListener('pointercancel', cancelarApretar);
        cancelarApretar();
        enModo.value = false;
    });

    return {
        elegidas,
        estaElegida,
        enModo,
        enOrden,
        clic,
        alApretar,
        alMenu,
        lasDe,
        alArrastrar,
        limpiar,
        salir,
        elegirTodas,
        elegirVarias,
    };
}
