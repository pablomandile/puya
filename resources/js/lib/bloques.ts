import type { BloqueDePlaylist, FilaDePlaylist } from '@/types/catalogo';

/*
 * Los bloques de una playlist (lo que queda al insertar un grupo) en la
 * pantalla. El servidor manda los ítems en orden, cada uno con el bloque más
 * chico donde está, y los bloques con su padre. Acá se arma la lista que se
 * ve: un encabezado antes de lo de cada bloque, con su sangría.
 *
 * Lo de un bloque va siempre seguido (el servidor no acepta otra cosa), así
 * que cada encabezado aparece una sola vez.
 */

/** Una fila de la tabla: el encabezado de un bloque, o un ítem. */
export type Entrada =
    | {
          tipo: 'bloque';
          clave: string;
          bloque: BloqueDePlaylist;
          /** Cuántos bloques tiene afuera (0: está suelto en la playlist). */
          nivel: number;
          /** Los bloques donde está, de afuera hacia adentro (sin él). */
          dentro: number[];
          /** Sus ítems (y los de sus bloques de adentro), y dónde están en `filas`. */
          items: number[];
          indices: number[];
          duracion: number;
          temas: number;
          pausas: number;
      }
    | {
          tipo: 'fila';
          clave: string;
          fila: FilaDePlaylist;
          /** Dónde está en `filas` (para reproducir y elegir). */
          indice: number;
          nivel: number;
          dentro: number[];
      };

/** Lo que manda «ordenar»: cada ítem y cada bloque, en orden, con el bloque donde quedó. */
export type EntradaDeOrden = {
    tipo: 'item' | 'bloque';
    id: number;
    en: number | null;
};

/** Los bloques que contienen a `id`, de afuera hacia adentro, con él al final. */
export function cadena(
    id: number | null | undefined,
    porId: Map<number, BloqueDePlaylist>,
): number[] {
    const ids: number[] = [];

    for (
        let b = id ?? null;
        b !== null && porId.has(b) && !ids.includes(b);
        b = porId.get(b)!.padre
    ) {
        ids.unshift(b);
    }

    return ids;
}

export function armarEntradas(
    filas: FilaDePlaylist[],
    bloques: BloqueDePlaylist[],
): Entrada[] {
    const porId = new Map(bloques.map((b) => [b.id, b]));
    const entradas: Entrada[] = [];
    const encabezados = new Map<number, Extract<Entrada, { tipo: 'bloque' }>>();
    let abiertos: number[] = [];

    filas.forEach((fila, indice) => {
        const dentro = cadena(fila.bloque, porId);

        // Se cierran los bloques que ya no siguen y se abren los nuevos.
        let comun = 0;

        while (
            comun < abiertos.length &&
            comun < dentro.length &&
            abiertos[comun] === dentro[comun]
        ) {
            comun++;
        }

        abiertos = abiertos.slice(0, comun);

        for (let n = comun; n < dentro.length; n++) {
            const bloque = porId.get(dentro[n])!;
            const encabezado = {
                tipo: 'bloque' as const,
                // Si por un error un bloque viniera partido, la clave igual es única.
                clave: encabezados.has(bloque.id)
                    ? `b${bloque.id}-${entradas.length}`
                    : `b${bloque.id}`,
                bloque,
                nivel: n,
                dentro: dentro.slice(0, n),
                items: [],
                indices: [],
                duracion: 0,
                temas: 0,
                pausas: 0,
            };

            entradas.push(encabezado);
            encabezados.set(bloque.id, encabezado);
            abiertos.push(bloque.id);
        }

        entradas.push({
            tipo: 'fila',
            clave: `i${fila.item}`,
            fila,
            indice,
            nivel: dentro.length,
            dentro,
        });

        for (const b of dentro) {
            const encabezado = encabezados.get(b)!;
            encabezado.items.push(fila.item);
            encabezado.indices.push(indice);
            encabezado.duracion += fila.duracion ?? 0;

            if (fila.tipo === 'pausa') {
                encabezado.pausas++;
            } else {
                encabezado.temas++;
            }
        }
    });

    return entradas;
}

/**
 * Después de arrastrar `movida` (la clave de una fila o de un encabezado), con
 * las filas de la tabla en el orden `enPantalla`: el orden nuevo para el
 * servidor. Null si no cambió nada.
 *
 * Un bloque se lleva todo lo suyo. Lo que se suelta entra en el bloque donde
 * cayó: justo debajo de un encabezado, primero adentro de ese bloque; entre
 * dos filas, en el bloque más chico que tienen las dos (entre el final de un
 * bloque y lo que sigue afuera, queda afuera).
 */
export function ordenNuevo(
    entradas: Entrada[],
    enPantalla: string[],
    movida: string,
): EntradaDeOrden[] | null {
    const porClave = new Map(entradas.map((e) => [e.clave, e]));
    const movidaEntrada = porClave.get(movida);

    if (!movidaEntrada) {
        return null;
    }

    // Lo que se mueve: la fila, o el bloque con todo lo suyo (en su orden).
    const seMueve =
        movidaEntrada.tipo === 'bloque'
            ? entradas.filter(
                  (e) =>
                      e.clave === movida ||
                      e.dentro.includes(movidaEntrada.bloque.id),
              )
            : [movidaEntrada];
    const claves = new Set(seMueve.map((e) => e.clave));

    const visibles = enPantalla.filter((c) => porClave.has(c));
    const donde = visibles.indexOf(movida);
    const resto = visibles.filter((c) => !claves.has(c));
    const antes = visibles.slice(0, donde).filter((c) => !claves.has(c)).length;

    const previa = porClave.get(resto[antes - 1]);
    const siguiente = porClave.get(resto[antes]);

    let en: number | null;

    if (previa?.tipo === 'bloque') {
        en = previa.bloque.id;
    } else {
        const a = previa?.dentro ?? [];
        // De un encabezado cuenta dónde está él (su `dentro` no lo incluye).
        const b = siguiente?.dentro ?? [];
        let comun = 0;

        while (comun < a.length && comun < b.length && a[comun] === b[comun]) {
            comun++;
        }

        en = comun > 0 ? a[comun - 1] : null;
    }

    const secuencia = [
        ...resto.slice(0, antes),
        ...seMueve.map((e) => e.clave),
        ...resto.slice(antes),
    ];

    const orden = secuencia.map((clave): EntradaDeOrden => {
        const e = porClave.get(clave)!;

        if (e.tipo === 'bloque') {
            return {
                tipo: 'bloque',
                id: e.bloque.id,
                en: clave === movida ? en : e.bloque.padre,
            };
        }

        return {
            tipo: 'item',
            id: e.fila.item,
            en: clave === movida ? en : (e.fila.bloque ?? null),
        };
    });

    const antesDeMover = entradas.map((e) => e.clave).join();
    const enAntes =
        movidaEntrada.tipo === 'bloque'
            ? movidaEntrada.bloque.padre
            : (movidaEntrada.fila.bloque ?? null);

    return secuencia.join() === antesDeMover && en === enAntes ? null : orden;
}
