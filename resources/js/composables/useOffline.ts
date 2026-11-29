import { reactive, ref } from 'vue';
import AudioController from '@/actions/App/Http/Controllers/AudioController';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
import { pedirJson } from '@/lib/http';
import { dispositivo } from '@/routes';
import type { FilaCancion } from '@/types/catalogo';

/**
 * Lo guardado en ESTE dispositivo para escuchar sin conexión (sólo admins).
 *
 * No se anota en el servidor a propósito: la misma persona entra desde el
 * teléfono y desde la compu, y lo que bajó en uno no está en el otro. La única
 * fuente de verdad son las claves de la caché del navegador.
 *
 * Portado de dharmify, donde se aprendió casi todo lo que dicen los
 * comentarios de abajo. Lo nuevo de Puya: lo que está sólo en la nube no se
 * trae al servidor para quedarse, sino a una copia temporal que se borra
 * apenas el dispositivo la bajó.
 */

/*
 * Sin número de versión, a propósito: si cambiara en un deploy, el service
 * worker le borraría al admin todo lo que bajó (puede ser un giga por wifi).
 */
export const CACHE_AUDIO = 'puya-audio-v1';

/** La ficha de cada pista guardada: todo lo que hace falta para mostrarla y reproducirla sin red. */
export type FichaGuardada = FilaCancion & {
    bytes: number;
    guardadaEn: string;
};

const guardadas = ref<Set<number>>(new Set());
/** Por pista: «Trayendo de la nube…», «45%», o el error. */
const progreso = reactive<Record<number, string>>({});
/** Por álbum: cuántas van de cuántas, mientras se guarda. */
const enCurso = reactive<Record<number, { hechas: number; total: number }>>({});

const urlAudio = (id: number) => AudioController.audio.url(id);

/*
 * La ficha vive en la MISMA caché que el audio, con una URL inventada que nunca
 * se pide por red: es lo que deja abrir «En este dispositivo» sin conexión con
 * títulos y carátulas, justo cuando hace falta.
 */
const urlFicha = (id: number) => `/dispositivo/ficha/${id}.json`;

const idDeUrl = (url: string) => {
    const m = url.match(/\/pistas\/(\d+)\/audio$/);

    return m ? Number(m[1]) : null;
};

const hayCache = () => typeof window !== 'undefined' && 'caches' in window;

/**
 * Si lo guardado es audio de verdad. `Response.ok` da true para un 202, que es
 * justo lo que contesta el servidor (un JSON de «está en la nube») cuando el
 * archivo no está; y si venció la sesión llega el HTML del login. Un MP3 nunca
 * empieza con `{` ni con `<`.
 */
const esAudio = async (res: Response | undefined): Promise<boolean> => {
    if (!res) {
        return false;
    }

    try {
        const blob = await res.clone().blob();

        if (blob.size === 0) {
            return false;
        }

        const primero = new Uint8Array(await blob.slice(0, 1).arrayBuffer())[0];

        return primero !== 0x7b && primero !== 0x3c;
    } catch {
        return false;
    }
};

/**
 * Si la pista está guardada acá. Le pregunta a la caché (no a `guardadas`, que
 * puede no estar al día): es lo que decide si el reproductor necesita la red.
 */
async function estaGuardada(id: number): Promise<boolean> {
    if (!hayCache()) {
        return false;
    }

    try {
        const cache = await caches.open(CACHE_AUDIO);

        return (await cache.match(urlAudio(id))) !== undefined;
    } catch {
        return false;
    }
}

/** Pinta lo que ya está guardado, y de paso barre lo que haya quedado roto. */
async function revisar(): Promise<void> {
    if (!hayCache()) {
        return;
    }

    const cache = await caches.open(CACHE_AUDIO);
    const ids = new Set<number>();

    for (const req of await cache.keys()) {
        const id = idDeUrl(req.url);

        if (id === null) {
            continue;
        }

        if (await esAudio(await cache.match(req))) {
            ids.add(id);
        } else {
            await cache.delete(req);
        }
    }

    guardadas.value = ids;
}

/** Todo lo guardado, con su ficha y lo que ocupa de verdad en este dispositivo. */
async function listar(): Promise<FichaGuardada[]> {
    if (!hayCache()) {
        return [];
    }

    await revisar();
    const cache = await caches.open(CACHE_AUDIO);

    const fichas = await Promise.all(
        [...guardadas.value].map(async (id) => {
            const [ficha, audio] = await Promise.all([
                cache.match(urlFicha(id)),
                cache.match(urlAudio(id)),
            ]);
            const datos = (await ficha
                ?.json()
                .catch(() => null)) as FichaGuardada | null;

            if (!datos) {
                return null;
            }

            return {
                ...datos,
                bytes: Number(
                    audio?.headers.get('Content-Length') ?? datos.bytes,
                ),
            };
        }),
    );

    return fichas.filter((f): f is FichaGuardada => f !== null);
}

/** Sin esto el navegador puede descartar lo guardado cuando necesita lugar. */
async function pedirPersistencia(): Promise<void> {
    if (navigator.storage?.persist && !(await navigator.storage.persisted())) {
        await navigator.storage.persist().catch(() => false);
    }
}

const { traerTemporal } = useTraerDeLaNube();

/**
 * Baja una pista y la guarda, con el porcentaje en `progreso`.
 *
 * Si el servidor contesta 202 (está sólo en la nube) la trae a una copia
 * temporal, la baja de ahí y le pide al servidor que la borre: no queda en el
 * servidor, queda en el dispositivo.
 */
async function guardar(pista: FilaCancion): Promise<boolean> {
    const id = pista.id;

    if (!hayCache()) {
        progreso[id] = 'Este navegador no puede guardar audio.';

        return false;
    }

    progreso[id] = 'Preparando…';
    let temporal = false;

    try {
        let res = await fetch(urlAudio(id));

        if (res.status === 202) {
            await res.body?.cancel();
            progreso[id] = 'Trayendo de la nube…';

            if (!(await traerTemporal(id))) {
                progreso[id] = 'No se pudo traer de la nube.';

                return false;
            }

            temporal = true;
            res = await fetch(urlAudio(id));
        }

        // `res.ok` no alcanza: el 202 también es «ok».
        if (res.status !== 200 || !res.body) {
            progreso[id] = 'No se pudo descargar.';

            return false;
        }

        const tipo = res.headers.get('Content-Type') || 'audio/mpeg';
        const total = Number(res.headers.get('Content-Length') || 0);
        const lector = res.body.getReader();
        const partes: BlobPart[] = [];
        let recibido = 0;

        for (;;) {
            const { done, value } = await lector.read();

            if (done) {
                break;
            }

            partes.push(value);
            recibido += value.length;

            if (total) {
                progreso[id] = `${Math.round((recibido / total) * 100)}%`;
            }
        }

        const blob = new Blob(partes, { type: tipo });

        if (!(await esAudio(new Response(blob)))) {
            progreso[id] = 'Lo que llegó no era el audio. Probá de nuevo.';

            return false;
        }

        const cache = await caches.open(CACHE_AUDIO);

        // Los headers son los que después usa el service worker para armar el
        // 206 y que se pueda adelantar sobre la copia guardada.
        await cache.put(
            urlAudio(id),
            new Response(blob, {
                status: 200,
                headers: {
                    'Content-Type': tipo,
                    'Content-Length': String(blob.size),
                    'Accept-Ranges': 'bytes',
                },
            }),
        );

        const ficha: FichaGuardada = {
            ...pista,
            // Guardada, ya no hay que traerla de ningún lado.
            enLaNube: false,
            bytes: blob.size,
            guardadaEn: new Date().toISOString(),
        };
        await cache.put(urlFicha(id), Response.json(ficha));
        await guardarLaPortada(cache, pista.album.portada);

        guardadas.value = new Set([...guardadas.value, id]);
        delete progreso[id];

        return true;
    } catch (e) {
        const lleno =
            e instanceof Error &&
            (e.name === 'QuotaExceededError' || /quota/i.test(e.message));

        progreso[id] = lleno
            ? 'No hay espacio en el dispositivo.'
            : 'No se pudo guardar.';

        return false;
    } finally {
        if (temporal) {
            // La copia temporal era sólo para esto: que no quede en el servidor.
            void pedirJson(AudioController.borrarTemporal.url(id), {
                method: 'DELETE',
            }).catch(() => {});
        }
    }
}

/**
 * Un álbum entero, de a una pista (lo que está en la nube tarda, y de a una
 * ninguna request dura demasiado). Devuelve cuántas fallaron.
 */
async function guardarAlbum(pistas: FilaCancion[]): Promise<number> {
    const albumId = pistas[0]?.album.id;

    if (albumId === undefined) {
        return 0;
    }

    await pedirPersistencia();

    const faltan = [];

    for (const p of pistas) {
        if (!(await estaGuardada(p.id))) {
            faltan.push(p);
        }
    }

    enCurso[albumId] = { hechas: 0, total: faltan.length };
    let fallidas = 0;

    for (const p of faltan) {
        if (!(await guardar(p))) {
            fallidas++;
        }

        enCurso[albumId].hechas++;
    }

    delete enCurso[albumId];
    await prepararLaPagina();

    return fallidas;
}

/**
 * Que «En este dispositivo» abra sin conexión: se la pide una vez con red y
 * el service worker se guarda la página y sus assets.
 */
async function prepararLaPagina(): Promise<void> {
    try {
        await fetch(dispositivo.url(), { headers: { Accept: 'text/html' } });
    } catch {
        // Sin red no se puede, y no es un error: se intentará la próxima vez.
    }
}

/**
 * La carátula, junto al audio: sin ella «En este dispositivo» se ve con
 * huecos justo sin conexión. No se borra al quitar una pista: la comparten
 * todas las del álbum.
 */
async function guardarLaPortada(
    cache: Cache,
    portada: string | null,
): Promise<void> {
    if (!portada || (await cache.match(portada))) {
        return;
    }

    try {
        const res = await fetch(portada);

        if (res.ok) {
            await cache.put(portada, res);
        }
    } catch {
        // Sin carátula igual se puede escuchar.
    }
}

async function borrar(id: number): Promise<void> {
    if (!hayCache()) {
        return;
    }

    const cache = await caches.open(CACHE_AUDIO);
    await Promise.all([cache.delete(urlAudio(id)), cache.delete(urlFicha(id))]);

    const copia = new Set(guardadas.value);
    copia.delete(id);
    guardadas.value = copia;
}

/** Cuánto ocupa la app en el dispositivo y cuánto lugar le dejan. */
async function espacio(): Promise<{ usado: number; total: number } | null> {
    if (!navigator.storage?.estimate) {
        return null;
    }

    const { usage, quota } = await navigator.storage.estimate();

    return { usado: usage ?? 0, total: quota ?? 0 };
}

export function useOffline() {
    return {
        guardadas,
        progreso,
        enCurso,
        revisar,
        estaGuardada,
        listar,
        guardar,
        guardarAlbum,
        borrar,
        espacio,
        prepararLaPagina,
    };
}
