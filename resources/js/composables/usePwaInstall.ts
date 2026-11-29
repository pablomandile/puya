import { computed, ref } from 'vue';

/**
 * Instalar Puya como app (PWA).
 *
 * El evento beforeinstallprompt lo captura un script en el <head> de
 * app.blade.php (window.__pwaInstall): llega antes de que monte Vue. Acá se
 * lee de ahí y se escuchan los eventos propios que dispara ese script.
 *
 * El estado es de módulo: la barra de «Instalá Puya», el ítem del menú y el
 * instructivo son la misma cosa vista desde tres lugares. Cerrar la barra la
 * cierra en todos lados.
 */

const STANDALONE = '(display-mode: standalone)';
/** Cerrar la barra la esconde un mes; el «Instalar app» del menú sigue ahí. */
const DIAS_CERRADA = 30;
const CLAVE_CERRADA = 'puya.avisoInstalar.cerradoEn';

const instalada = ref(false);
/** Chrome ofreció instalar. Queda en true aunque el prompt ya se haya usado. */
const ofrecida = ref(false);
const ayudaAbierta = ref(false);
const cerradaEn = ref<number | null>(null);

let iniciado = false;

/** iOS/iPadOS Safari no dispara beforeinstallprompt: se instala a mano. */
const esIosSafari = (): boolean => {
    const ua = navigator.userAgent;
    const ios =
        /iPad|iPhone|iPod/.test(ua) ||
        // iPadOS se presenta como Mac; se lo distingue por el táctil.
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    // Chrome, Firefox y Edge en iOS no pueden instalar PWAs.
    return ios && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
};

const yaInstalada = (): boolean =>
    window.matchMedia?.(STANDALONE).matches === true ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true ||
    window.__pwaInstall?.installed === true;

function iniciar(): void {
    if (iniciado || typeof window === 'undefined') {
        return;
    }

    iniciado = true;
    instalada.value = yaInstalada();
    ofrecida.value = !!window.__pwaInstall?.prompt;

    try {
        const guardado = Number(localStorage.getItem(CLAVE_CERRADA));
        cerradaEn.value = guardado > 0 ? guardado : null;
    } catch {
        // Sin almacenamiento (ventana privada): la barra vuelve en cada visita.
    }

    window.addEventListener('pwa:installable', () => (ofrecida.value = true));
    window.addEventListener('pwa:installed', () => (instalada.value = true));
    window
        .matchMedia?.(STANDALONE)
        .addEventListener?.('change', (e) => (instalada.value = e.matches));
}

const esIos = typeof window !== 'undefined' && esIosSafari();

/** Se puede instalar (o explicar cómo, en iOS) y todavía no está instalada. */
const sePuedeInstalar = computed(
    () => !instalada.value && (ofrecida.value || esIos),
);

const barraVisible = computed(
    () =>
        sePuedeInstalar.value &&
        (cerradaEn.value === null ||
            Date.now() - cerradaEn.value > DIAS_CERRADA * 86_400_000),
);

function cerrarBarra(): void {
    cerradaEn.value = Date.now();

    try {
        localStorage.setItem(CLAVE_CERRADA, String(cerradaEn.value));
    } catch {
        // Sin almacenamiento: se cierra por esta visita.
    }
}

/**
 * Lanza el instalador del navegador. El prompt sirve una sola vez: si ya se
 * usó (o es iOS), se explica cómo hacerlo desde el menú del navegador.
 */
async function instalar(): Promise<void> {
    const prompt = window.__pwaInstall?.prompt;

    if (!prompt) {
        ayudaAbierta.value = true;

        return;
    }

    window.__pwaInstall!.prompt = null;
    await prompt.prompt();
    const { outcome } = await prompt.userChoice;

    if (outcome === 'accepted') {
        instalada.value = true;
    }
}

export function usePwaInstall() {
    iniciar();

    return {
        instalada,
        sePuedeInstalar,
        barraVisible,
        ayudaAbierta,
        esIos,
        instalar,
        cerrarBarra,
    };
}
