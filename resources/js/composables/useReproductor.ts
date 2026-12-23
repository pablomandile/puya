import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AudioController from '@/actions/App/Http/Controllers/AudioController';
import EscuchaController from '@/actions/App/Http/Controllers/EscuchaController';
import { useOffline } from '@/composables/useOffline';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
import { tokenXsrf } from '@/lib/http';
import { esPausa, silencio } from '@/lib/pausa';
import type { EnLaCola, FilaCancion } from '@/types/catalogo';

/**
 * El reproductor: uno solo para toda la app.
 *
 * El estado vive a nivel de módulo (no dentro de un componente) y el <audio>
 * se crea una sola vez: como el layout es persistente, la música sigue al
 * navegar entre páginas.
 *
 * Lo que está sólo en la nube responde 202 y el <audio> no lo puede reproducir:
 * se trae primero (con el mismo polling tolerante que usa la página del álbum)
 * y recién después se le da play. Mientras suena una, la siguiente que esté en
 * la nube se va trayendo de fondo, para que el salto entre temas no espere.
 *
 * La cola de una playlist puede tener pausas: un silencio de N segundos, sin
 * archivo. Se «tocan» con el mismo <audio>, sonando un segundo de silencio en
 * bucle, y la cuenta se lleva con el reloj. Un setTimeout no serviría: con la
 * pantalla bloqueada el celular congela los timers y no deja arrancar audio
 * sin un toque; con el <audio> sonando, nada se corta.
 *
 * Un tema dividido en partes suena sólo en su tramo (desde/hasta de la fila):
 * se salta al inicio al cargar, se pasa al siguiente al llegar al fin, y la
 * barra muestra el tramo, de 0 a lo que dura.
 *
 * Para las estadísticas que ve el superadmin, cuenta cuánto suena de verdad
 * cada tema (adelantar no suma) y le avisa al servidor cada tanto: ver
 * «Lo que se escucha», más abajo.
 */

export type ModoRepetir = 'no' | 'lista' | 'tema';

/** Volver al principio del tema en vez de ir al anterior, pasado este tiempo. */
const REINICIAR_DESPUES_DE_SEG = 3;
/** Con tantos errores seguidos se deja de saltar al siguiente. */
const MAXIMO_DE_ERRORES_SEGUIDOS = 3;

const cola = ref<EnLaCola[]>([]);
const indice = ref(-1);
const sonando = ref(false);
const esperando = ref(false);
const trayendo = ref(false);
const transcurrido = ref(0);
const duracion = ref<number | null>(null);
const volumen = ref(leer('puya.volumen', 1));
const silenciado = ref(false);
const repetir = ref<ModoRepetir>(leer<ModoRepetir>('puya.repetir', 'no'));

/** Pistas que se trajeron de la nube en esta sesión: ya no hay que esperar. */
const traidas = reactive(new Set<number>());

const actual = computed(() => cola.value[indice.value] ?? null);
/** Lo que suena, si es un tema (no una pausa). */
const cancion = computed(() =>
    esPausa(actual.value) ? null : (actual.value as FilaCancion | null),
);
/** Lo que suena, si es una pausa. */
const pausa = computed(() => (esPausa(actual.value) ? actual.value : null));

let audio: HTMLAudioElement | null = null;
/** Cada carga tiene su número: si mientras se traía una se eligió otra, la vieja no pisa. */
let carga = 0;
let erroresSeguidos = 0;
let reintentada = new Set<number>();
let reanudarEn: number | null = null;
/** Las playlists (paso 6) dicen qué temas desmarcó el oyente. */
let saltear: (p: EnLaCola) => boolean = () => false;
/**
 * La cuenta de la pausa que suena: los segundos que ya corrieron y desde
 * cuándo (performance.now) corre ahora; null si está en pausa.
 */
let cuenta: { acumulado: number; desde: number | null } | null = null;
/** El tramo del archivo que suena, en segundos (fin null: hasta el final). */
let inicio = 0;
let fin: number | null = null;
/** Ya se llegó al fin del tramo: que no se pase al siguiente dos veces. */
let terminoElTramo = false;

const { traer } = useTraerDeLaNube();

/* ---------- Lo que se escucha (estadísticas) ---------- */

/** Cada cuánto se avisa mientras suena: si se cierra la pestaña, se pierde menos que esto. */
const AVISAR_CADA_SEG = 30;
/** Menos que esto (un tema salteado enseguida) no se avisa. */
const MINIMO_PARA_AVISAR_SEG = 5;
/** Entre dos `timeupdate` pasan ~0,25 s: un salto más grande es adelantar, y no suma. */
const SALTO_SEG = 2;

/**
 * La escucha del tema que suena: una `clave` propia (la misma en todos los
 * avisos, así el servidor la actualiza), los segundos que sonó y hasta dónde
 * ya se avisó.
 */
let escucha: {
    clave: string;
    pista: number;
    playlist: number | null;
    segundos: number;
    avisados: number;
    ultimoT: number | null;
} | null = null;
/** De qué playlist viene la cola que suena (null: un álbum, unas canciones). */
let playlistDeLaCola: number | null = null;

function empezarEscucha(p: FilaCancion): void {
    cerrarEscucha();
    escucha = {
        clave: crypto.randomUUID(),
        pista: p.id,
        playlist: playlistDeLaCola,
        segundos: 0,
        avisados: 0,
        ultimoT: null,
    };
}

/** Con cada `timeupdate` de un tema: suma lo que sonó desde el anterior. */
function contarEscucha(t: number): void {
    if (!escucha || !sonando.value) {
        return;
    }

    if (escucha.ultimoT !== null) {
        const paso = t - escucha.ultimoT;

        if (paso > 0 && paso < SALTO_SEG) {
            escucha.segundos += paso;
        }
    }

    escucha.ultimoT = t;

    if (escucha.segundos - escucha.avisados >= AVISAR_CADA_SEG) {
        avisarEscucha();
    }
}

/**
 * Le dice al servidor cuánto lleva. `keepalive`: sale aunque se esté
 * cerrando la pestaña. Sin conexión no se intenta (lo guardado en el
 * dispositivo suena igual, pero no cuenta); si falla, no se insiste.
 */
function avisarEscucha(): void {
    if (!escucha) {
        return;
    }

    const segundos = Math.floor(escucha.segundos);

    if (
        segundos < MINIMO_PARA_AVISAR_SEG ||
        segundos <= escucha.avisados ||
        !navigator.onLine
    ) {
        return;
    }

    escucha.avisados = segundos;

    void fetch(EscuchaController.store.url(), {
        method: 'POST',
        keepalive: true,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': tokenXsrf(),
        },
        body: JSON.stringify({
            clave: escucha.clave,
            pista: escucha.pista,
            playlist: escucha.playlist,
            segundos,
        }),
    }).catch(() => {});
}

function cerrarEscucha(): void {
    avisarEscucha();
    escucha = null;
}
const { estaGuardada } = useOffline();

function leer<T>(clave: string, porDefecto: T): T {
    try {
        const valor = localStorage.getItem(clave);

        return valor === null ? porDefecto : (JSON.parse(valor) as T);
    } catch {
        return porDefecto;
    }
}

function guardar(clave: string, valor: unknown): void {
    try {
        localStorage.setItem(clave, JSON.stringify(valor));
    } catch {
        // Sin almacenamiento (ventana privada): sólo no se recuerda.
    }
}

watch(volumen, (v) => {
    if (audio) {
        audio.volume = v;
    }

    guardar('puya.volumen', v);
});
watch(silenciado, (s) => audio && (audio.muted = s));
watch(repetir, (r) => guardar('puya.repetir', r));

const enLaNube = (p: FilaCancion) => p.enLaNube && !traidas.has(p.id);

/* ---------- El <audio> ---------- */

function elAudio(): HTMLAudioElement {
    if (audio) {
        return audio;
    }

    audio = new Audio();
    audio.preload = 'auto';
    audio.volume = volumen.value;

    audio.addEventListener('play', () => {
        sonando.value = true;

        if (escucha) {
            escucha.ultimoT = audio!.currentTime;
        }

        if (cuenta && cuenta.desde === null) {
            cuenta.desde = performance.now();
        }
    });
    audio.addEventListener('pause', () => {
        sonando.value = false;

        if (escucha) {
            avisarEscucha();
            escucha.ultimoT = null;
        }

        if (cuenta && cuenta.desde !== null) {
            cuenta.acumulado += (performance.now() - cuenta.desde) / 1000;
            cuenta.desde = null;
        }
    });
    audio.addEventListener('waiting', () => (esperando.value = true));
    audio.addEventListener('playing', () => {
        esperando.value = false;
        erroresSeguidos = 0;
        traerLaSiguiente();
    });
    audio.addEventListener('canplay', () => (esperando.value = false));
    audio.addEventListener('timeupdate', () => {
        if (cuenta) {
            avanzarLaPausa();

            return;
        }

        const t = audio!.currentTime;
        transcurrido.value = Math.max(0, t - inicio);
        contarEscucha(t);

        if (fin === null || t < fin) {
            terminoElTramo = false;
        } else if (!terminoElTramo) {
            terminoElTramo = true;
            alTerminar();
        }
    });
    audio.addEventListener('durationchange', () => {
        // El silencio dura un segundo: la duración de la pausa es otra.
        if (!cuenta && isFinite(audio!.duration)) {
            duracion.value = largoDelTramo(audio!.duration);
            posicionEnElSistema();
        }
    });
    audio.addEventListener('loadedmetadata', () => {
        if (reanudarEn !== null) {
            audio!.currentTime = reanudarEn;
            reanudarEn = null;
        }
    });
    audio.addEventListener('seeked', () => {
        posicionEnElSistema();

        // Adelantar o volver no suma: se sigue contando desde donde quedó.
        if (escucha) {
            escucha.ultimoT = audio!.currentTime;
        }
    });
    audio.addEventListener('ended', alTerminar);
    audio.addEventListener('error', alFallar);

    controlesDelSistema();

    // Antes de que se cierre o se esconda la pestaña, que avise lo que lleva.
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            avisarEscucha();
        }
    });
    window.addEventListener('pagehide', avisarEscucha);

    return audio;
}

async function darPlay(): Promise<void> {
    try {
        await elAudio().play();
    } catch (e) {
        // Cambiar de tema mientras arrancaba el anterior aborta su play(): no es un error.
        if ((e as DOMException).name !== 'AbortError') {
            sonando.value = false;
        }
    }
}

/** Carga el tema (o la pausa) `i` de la cola y lo reproduce. */
async function cargar(i: number): Promise<void> {
    const pista = cola.value[i];

    if (!pista) {
        return;
    }

    const mia = ++carga;
    const a = elAudio();

    cerrarEscucha();

    a.pause();
    indice.value = i;
    transcurrido.value = 0;
    duracion.value = pista.duracion;
    reanudarEn = null;
    trayendo.value = false;
    inicio = 0;
    fin = null;
    terminoElTramo = false;

    if (esPausa(pista)) {
        cuenta = { acumulado: 0, desde: null };
        metadatosDeLaPausa();
        a.loop = true;
        a.src = silencio();
        await darPlay();

        return;
    }

    cuenta = null;
    empezarEscucha(pista);
    a.loop = false;
    inicio = pista.desde ?? 0;
    fin = pista.hasta ?? null;
    // Una parte arranca en su inicio: se salta ahí apenas se sabe la duración.
    reanudarEn = inicio > 0 ? inicio : null;
    metadatosEnElSistema(pista);

    /*
     * Lo guardado en el dispositivo lo sirve el service worker: no hay que
     * traerlo de ningún lado (y sin conexión, intentarlo fallaría).
     */
    if (enLaNube(pista) && !(await estaGuardada(pista.id))) {
        if (mia !== carga) {
            return;
        }

        trayendo.value = true;
        const ok = await traer(pista.id);

        // Mientras se traía, alguien eligió otro tema.
        if (mia !== carga) {
            return;
        }

        trayendo.value = false;

        if (!ok) {
            fallo(pista);

            return;
        }

        traidas.add(pista.id);
    }

    a.src = AudioController.audio.url(pista.id);
    await darPlay();
}

/**
 * El <audio> no pudo con el archivo. Lo más común: estaba en la nube aunque la
 * lista no lo supiera (lo liberó un admin hace un rato), y el servidor contestó
 * 202. Se trae y se reintenta una vez, desde donde iba.
 */
async function alFallar(): Promise<void> {
    const pista = cancion.value;

    if (!pista || !audio?.getAttribute('src')) {
        return;
    }

    const mia = carga;

    if (!reintentada.has(pista.id)) {
        reintentada.add(pista.id);
        trayendo.value = true;
        const ok = await traer(pista.id);

        if (mia !== carga) {
            return;
        }

        trayendo.value = false;

        if (ok) {
            traidas.add(pista.id);
            reanudarEn =
                inicio + transcurrido.value > 0
                    ? inicio + transcurrido.value
                    : null;
            audio.load();
            await darPlay();

            return;
        }
    }

    fallo(pista);
}

function fallo(pista: FilaCancion): void {
    trayendo.value = false;
    sonando.value = false;
    erroresSeguidos++;
    toast.error(`No se pudo reproducir «${pista.titulo}».`);

    if (erroresSeguidos < MAXIMO_DE_ERRORES_SEGUIDOS) {
        siguiente(true);
    }
}

/** Lo que dura el tramo que suena, sabiendo lo que dura el archivo. */
function largoDelTramo(delArchivo: number): number {
    return Math.max(0, (fin ?? delArchivo) - inicio);
}

function alTerminar(): void {
    if (repetir.value === 'tema') {
        // Otra vuelta es otra escucha.
        if (cancion.value) {
            empezarEscucha(cancion.value);
        }

        elAudio().currentTime = inicio;
        void darPlay();

        return;
    }

    siguiente(true);
}

/** Cuánto lleva la pausa que suena, en segundos. */
function lleva(): number {
    if (!cuenta) {
        return 0;
    }

    return (
        cuenta.acumulado +
        (cuenta.desde === null ? 0 : (performance.now() - cuenta.desde) / 1000)
    );
}

/** Con cada `timeupdate` del silencio: mueve la cuenta y, al llegar, sigue. */
function avanzarLaPausa(): void {
    const total = pausa.value?.duracion ?? 0;
    const t = lleva();

    transcurrido.value = Math.min(t, total);

    if (t >= total) {
        siguiente(true);
    }
}

/** Mueve la cuenta de la pausa a `segundos` (la barra, «anterior»). */
function moverLaPausa(segundos: number): void {
    if (!cuenta) {
        return;
    }

    cuenta.acumulado = Math.max(0, segundos);
    cuenta.desde = sonando.value ? performance.now() : null;
    transcurrido.value = cuenta.acumulado;
    posicionEnElSistema();
}

/* ---------- La cola ---------- */

/** El índice del próximo tema que no se saltea, o null si no hay. */
function proximo(
    desde: number,
    paso: 1 | -1,
    darLaVuelta: boolean,
): number | null {
    const n = cola.value.length;

    for (let k = 1; k <= n; k++) {
        let i = desde + paso * k;

        if (i < 0 || i >= n) {
            if (!darLaVuelta) {
                return null;
            }

            i = (i + n) % n;
        }

        if (!saltear(cola.value[i])) {
            return i;
        }
    }

    return null;
}

/**
 * Arranca una cola nueva (un álbum, una lista, unas canciones) desde el tema
 * elegido. Si el elegido está desmarcado, se reproduce igual: lo pidió.
 */
function reproducir(
    pistas: EnLaCola[],
    desde = 0,
    opciones: {
        saltear?: (p: EnLaCola) => boolean;
        /** Si la cola es una playlist: su id, para las estadísticas. */
        playlist?: number;
    } = {},
): void {
    cola.value = [...pistas];
    playlistDeLaCola = opciones.playlist ?? null;
    saltear = opciones.saltear ?? (() => false);
    erroresSeguidos = 0;
    reintentada = new Set();

    let i = Math.min(Math.max(desde, 0), pistas.length - 1);

    // Con «Reproducir» (sin elegir tema), el primero que no esté desmarcado.
    if (desde === 0 && pistas[0] && saltear(pistas[0])) {
        i = proximo(0, 1, false) ?? 0;
    }

    void cargar(i);
}

/** `automatico`: terminó el tema (o falló), no lo pidió nadie. */
function siguiente(automatico = false): void {
    if (!actual.value) {
        return;
    }

    const i = proximo(indice.value, 1, repetir.value !== 'no');

    if (i === null) {
        // Fin de la cola: queda el último tema, en pausa y al principio.
        if (automatico) {
            if (cuenta) {
                cuenta.desde = null;
                cuenta.acumulado = 0;
                transcurrido.value = 0;
            }

            elAudio().pause();
            elAudio().currentTime = inicio;
        }

        return;
    }

    void cargar(i);
}

function anterior(): void {
    if (!actual.value) {
        return;
    }

    if (transcurrido.value > REINICIAR_DESPUES_DE_SEG) {
        volverAlPrincipio();

        return;
    }

    const i = proximo(indice.value, -1, repetir.value === 'lista');

    if (i === null) {
        volverAlPrincipio();

        return;
    }

    void cargar(i);
}

function volverAlPrincipio(): void {
    if (cuenta) {
        moverLaPausa(0);
    } else {
        elAudio().currentTime = inicio;
    }
}

function alternar(): void {
    if (!actual.value || trayendo.value) {
        return;
    }

    if (sonando.value) {
        elAudio().pause();
    } else {
        void darPlay();
    }
}

function adelantar(segundos: number): void {
    if (!audio || !actual.value) {
        return;
    }

    if (cuenta) {
        moverLaPausa(Math.min(segundos, pausa.value?.duracion ?? segundos));

        return;
    }

    // La barra va de 0 a lo que dura el tramo: no se sale de él.
    const tope = duracion.value ?? largoDelTramo(audio.duration);
    audio.currentTime =
        inicio +
        Math.max(0, Math.min(segundos, isFinite(tope) ? tope : segundos));
    transcurrido.value = audio.currentTime - inicio;
}

function cambiarRepetir(): void {
    repetir.value = ({ no: 'lista', lista: 'tema', tema: 'no' } as const)[
        repetir.value
    ];
}

/**
 * El próximo tema que va a sonar después de `desde`, salteando las pausas y lo
 * desmarcado. Null si no hay.
 */
function proximoTema(desde = indice.value): FilaCancion | null {
    let i: number | null = desde;

    for (let vueltas = 0; vueltas < cola.value.length; vueltas++) {
        i = proximo(i, 1, repetir.value !== 'no');

        if (i === null || i === indice.value) {
            return null;
        }

        const p = cola.value[i];

        if (!esPausa(p)) {
            return p;
        }
    }

    return null;
}

/** Lo que sigue (para «Después: …» durante una pausa). */
const despues = computed(() =>
    indice.value < 0 ? null : proximoTema(indice.value),
);

/**
 * Mientras suena una (o mientras corre una pausa), el próximo tema que esté en
 * la nube se trae de fondo: la pausa se aprovecha para traerlo.
 */
function traerLaSiguiente(): void {
    const pista = proximoTema();

    if (pista && enLaNube(pista)) {
        void estaGuardada(pista.id).then(
            (guardada) =>
                !guardada &&
                traer(pista.id).then((ok) => ok && traidas.add(pista.id)),
        );
    }
}

/* ---------- Pantalla bloqueada y teclas multimedia (Media Session) ---------- */

function metadatosEnElSistema(p: FilaCancion): void {
    if (!('mediaSession' in navigator)) {
        return;
    }

    const portada = p.album.portada
        ? new URL(p.album.portada, window.location.origin).href
        : new URL('/icons/icon-512.png?v=2', window.location.origin).href;

    navigator.mediaSession.metadata = new MediaMetadata({
        title: p.parte ? `${p.titulo} · Parte ${p.parte}` : p.titulo,
        artist: p.interprete ?? '',
        album: p.album.titulo,
        artwork: [{ src: portada }],
    });
}

/** En la pantalla bloqueada, la pausa: su nota (o «Pausa»), y qué sigue. */
function metadatosDeLaPausa(): void {
    if (!('mediaSession' in navigator)) {
        return;
    }

    const sigue = proximoTema();

    navigator.mediaSession.metadata = new MediaMetadata({
        title: pausa.value?.nota ?? 'Pausa',
        artist: sigue ? `Sigue: ${sigue.titulo}` : '',
        album: '',
        artwork: [
            {
                src: new URL('/icons/icon-512.png?v=2', window.location.origin)
                    .href,
            },
        ],
    });
}

function posicionEnElSistema(): void {
    if (!('mediaSession' in navigator) || !audio) {
        return;
    }

    if (cuenta && pausa.value) {
        try {
            navigator.mediaSession.setPositionState({
                duration: pausa.value.duracion,
                position: Math.min(lleva(), pausa.value.duracion),
                playbackRate: 1,
            });
        } catch {
            // No es grave.
        }

        return;
    }

    if (!isFinite(audio.duration)) {
        return;
    }

    const largo = largoDelTramo(audio.duration);

    try {
        navigator.mediaSession.setPositionState({
            duration: largo,
            position: Math.min(Math.max(0, audio.currentTime - inicio), largo),
            playbackRate: audio.playbackRate,
        });
    } catch {
        // Algunos navegadores lo rechazan mientras cargan: no es grave.
    }
}

function controlesDelSistema(): void {
    if (!('mediaSession' in navigator)) {
        return;
    }

    const acciones: [MediaSessionAction, MediaSessionActionHandler][] = [
        ['play', () => void darPlay()],
        ['pause', () => audio?.pause()],
        ['previoustrack', () => anterior()],
        ['nexttrack', () => siguiente()],
        ['seekto', (d) => d.seekTime !== undefined && adelantar(d.seekTime)],
        [
            'seekbackward',
            (d) => adelantar(transcurrido.value - (d.seekOffset ?? 10)),
        ],
        [
            'seekforward',
            (d) => adelantar(transcurrido.value + (d.seekOffset ?? 10)),
        ],
    ];

    for (const [accion, hacer] of acciones) {
        try {
            navigator.mediaSession.setActionHandler(accion, hacer);
        } catch {
            // Acción que este navegador no conoce.
        }
    }

    watch(sonando, (s) => {
        navigator.mediaSession.playbackState = s ? 'playing' : 'paused';
        posicionEnElSistema();
    });
}

/* ---------- Tocar una fila ---------- */

const sinMouse =
    typeof window !== 'undefined' && window.matchMedia('(hover: none)').matches;

/**
 * Doble clic en una fila la reproduce, como en un reproductor de escritorio.
 * En una pantalla táctil no hay doble clic: alcanza con tocarla. Los botones y
 * links de la fila (el álbum, la información) hacen lo suyo.
 */
function tocarFila(e: MouseEvent, reproducirla: () => void): void {
    if ((e.target as HTMLElement).closest('a, button, input, label')) {
        return;
    }

    if (e.type === 'dblclick' || sinMouse) {
        window.getSelection()?.removeAllRanges();
        reproducirla();
    }
}

export function useReproductor() {
    return {
        cola,
        indice,
        actual,
        cancion,
        pausa,
        despues,
        sonando,
        esperando,
        trayendo,
        transcurrido,
        duracion,
        volumen,
        silenciado,
        repetir,
        traidas,
        reproducir,
        siguiente,
        anterior,
        alternar,
        adelantar,
        cambiarRepetir,
        tocarFila,
        enLaNube,
    };
}
