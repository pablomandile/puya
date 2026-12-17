import { reactive } from 'vue';
import AudioController from '@/actions/App/Http/Controllers/AudioController';
import PistaController from '@/actions/App/Http/Controllers/PistaController';
import { esperar, pedirJson } from '@/lib/http';

/**
 * Trae pistas de la nube al servidor.
 *
 * Traer una pista corre dentro de la request y puede tardar más de lo que el
 * proxy del hosting espera: la request se corta, pero el archivo sigue
 * bajando del otro lado. Por eso un corte no es un fracaso: se pregunta el
 * estado cada pocos segundos hasta que aparece (aprendido en dharmify).
 *
 * El reproductor (paso 3) usa lo mismo cuando alguien le da play a algo que
 * está sólo en la nube.
 */
const ESPERA_MS = 4000;
const INTENTOS = 45; // 3 minutos

/** Por pista: qué está pasando, para mostrarlo en la fila. */
const estados = reactive<Record<number, 'trayendo' | 'error'>>({});

async function traer(id: number): Promise<boolean> {
    estados[id] = 'trayendo';

    try {
        const { status } = await pedirJson(PistaController.traer.url(id));

        if (status === 200) {
            delete estados[id];

            return true;
        }

        // Un «no» explícito del servidor es definitivo.
        if (status === 404 || status === 502) {
            estados[id] = 'error';

            return false;
        }
    } catch {
        // Se cortó la request; el archivo puede seguir viniendo.
    }

    for (let i = 0; i < INTENTOS; i++) {
        await esperar(ESPERA_MS);

        try {
            const { datos } = await pedirJson<{ enServer: boolean }>(
                PistaController.estado.url(id),
                { method: 'GET' },
            );

            if (datos.enServer) {
                delete estados[id];

                return true;
            }
        } catch {
            // Sin red un momento: se sigue esperando.
        }
    }

    estados[id] = 'error';

    return false;
}

/**
 * Igual que traer(), pero a una copia temporal: sólo para descargarla (el ZIP
 * del álbum, y en el paso del modo sin conexión, el dispositivo). No queda
 * «en el servidor» y se borra apenas se descargó.
 */
async function traerTemporal(id: number): Promise<boolean> {
    estados[id] = 'trayendo';

    try {
        const { status } = await pedirJson(
            AudioController.prepararTemporal.url(id),
        );

        if (status === 200) {
            delete estados[id];

            return true;
        }

        if (status === 404 || status === 502) {
            estados[id] = 'error';

            return false;
        }
    } catch {
        // Se cortó la request; el archivo puede seguir viniendo.
    }

    for (let i = 0; i < INTENTOS; i++) {
        await esperar(ESPERA_MS);

        try {
            const { datos } = await pedirJson<{
                enServer: boolean;
                temporal: boolean;
            }>(PistaController.estado.url(id), { method: 'GET' });

            if (datos.enServer || datos.temporal) {
                delete estados[id];

                return true;
            }
        } catch {
            // Sin red un momento: se sigue esperando.
        }
    }

    estados[id] = 'error';

    return false;
}

/**
 * Que el servidor borre la copia temporal. Se pide también cuando traerla
 * falló: si la nube la termina de mandar después de que dejamos de esperar,
 * así no queda. Si el pedido no llega, la barre el servidor solo.
 */
async function borrarTemporal(id: number): Promise<void> {
    try {
        await pedirJson(AudioController.borrarTemporal.url(id), {
            method: 'DELETE',
        });
    } catch {
        // Sin red: queda para el barrido del servidor.
    }
}

export function useTraerDeLaNube() {
    return { estados, traer, traerTemporal, borrarTemporal };
}
