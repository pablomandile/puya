import { reactive, ref } from 'vue';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import { pedirJson, primerError } from '@/lib/http';

/**
 * Importa carpetas de la nube a la biblioteca, en pasos cortos:
 *   1. registrar el álbum y sus pistas (rápido, no baja nada);
 *   2. leer los tags de a tres pistas por request hasta terminar.
 *
 * Así ninguna request dura lo suficiente para que el hosting la corte, y si
 * algo falla, volver a importar retoma lo que quedó sin leer.
 */
const TANDA = 3;
const REINTENTOS = 2;

export type Tarea = {
    carpeta: string;
    nombre: string;
    estado: 'esperando' | 'registrando' | 'leyendo' | 'listo' | 'error';
    leidas: number;
    total: number;
    mensaje: string;
    album: { id: number; titulo: string } | null;
};

export function useImportarDeLaNube() {
    const tareas = ref<Tarea[]>([]);
    const trabajando = ref(false);

    /** Lee los tags pendientes de un álbum ya registrado. */
    async function leerPendientes(
        albumId: number,
        pendientes: number[],
        alAvanzar: (leidas: number, titulo?: string) => void = () => {},
    ): Promise<{ fallidas: number }> {
        const intentos: Record<number, number> = {};
        const cola = [...pendientes];
        let leidas = 0;
        let fallidas = 0;

        while (cola.length) {
            const tanda = cola.splice(0, TANDA);
            const { status, datos } = await pedirJson<{
                leidas: number[];
                fallidas: number[];
                album: { titulo: string };
            }>(NubeController.leer.url(albumId), {
                body: { pistas: tanda },
            }).catch(() => ({
                status: 0,
                datos: { leidas: [], fallidas: tanda } as any,
            }));

            if (status !== 200 && status !== 0) {
                throw new Error(
                    primerError(datos) ?? `Error del servidor (${status})`,
                );
            }

            leidas += datos.leidas?.length ?? 0;

            // Una lectura que falló (la red, un timeout) se reintenta un par de veces.
            for (const id of datos.fallidas ?? []) {
                intentos[id] = (intentos[id] ?? 0) + 1;

                if (intentos[id] <= REINTENTOS) {
                    cola.push(id);
                } else {
                    fallidas++;
                }
            }

            alAvanzar(leidas, datos.album?.titulo);
        }

        return { fallidas };
    }

    async function importarUna(fuenteId: number, tarea: Tarea) {
        tarea.estado = 'registrando';
        tarea.mensaje = 'Leyendo la carpeta…';

        const { status, datos } = await pedirJson<{
            album: { id: number; titulo: string };
            nuevas: number;
            pendientes: number[];
        }>(NubeController.importar.url(fuenteId), {
            body: { carpeta: tarea.carpeta },
        });

        if (status !== 200) {
            throw new Error(
                primerError(datos) ?? `Error del servidor (${status})`,
            );
        }

        tarea.album = datos.album;
        tarea.total = datos.pendientes.length;
        tarea.estado = 'leyendo';
        tarea.mensaje = '';

        const { fallidas } = await leerPendientes(
            datos.album.id,
            datos.pendientes,
            (leidas, titulo) => {
                tarea.leidas = leidas;

                if (titulo && tarea.album) {
                    tarea.album.titulo = titulo;
                }
            },
        );

        tarea.estado = 'listo';
        tarea.mensaje =
            (datos.nuevas === 0
                ? 'Ya estaba al día. '
                : `${datos.nuevas} pistas nuevas. `) +
            (fallidas
                ? `No se pudieron leer los tags de ${fallidas}: reintentá más tarde.`
                : '');
    }

    /** Encola carpetas y las importa de a una. */
    async function importar(
        fuenteId: number,
        carpetas: { ruta: string; nombre: string }[],
    ) {
        for (const c of carpetas) {
            if (
                !tareas.value.some(
                    (t) =>
                        t.carpeta === c.ruta &&
                        t.estado !== 'listo' &&
                        t.estado !== 'error',
                )
            ) {
                tareas.value.push(
                    reactive({
                        carpeta: c.ruta,
                        nombre: c.nombre,
                        estado: 'esperando',
                        leidas: 0,
                        total: 0,
                        mensaje: '',
                        album: null,
                    }) as Tarea,
                );
            }
        }

        if (trabajando.value) {
            return;
        }

        trabajando.value = true;

        let tarea: Tarea | undefined;

        while ((tarea = tareas.value.find((t) => t.estado === 'esperando'))) {
            try {
                await importarUna(fuenteId, tarea);
            } catch (e) {
                tarea.estado = 'error';
                tarea.mensaje =
                    e instanceof Error ? e.message : 'Se cortó la conexión.';
            }
        }

        trabajando.value = false;
    }

    return { tareas, trabajando, importar, leerPendientes };
}
