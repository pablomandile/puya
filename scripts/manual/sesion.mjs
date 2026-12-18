/**
 * Ayudantes de Playwright para los scripts del manual: el navegador, las pestañas
 * de compu y de celular, y entrar con una de las cuentas de ejemplo.
 */
import { chromium } from 'playwright';
import { artisan, BASE, clave } from './entorno.mjs';

export const COMPU = { viewport: { width: 1280, height: 860 } };
export const CELULAR = {
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
};

/** Los emails de las cuentas de ejemplo, como los define el ManualSeeder. */
const CUENTAS = {
    admin: 'ana@ejemplo.test',
    editor: 'lucia@ejemplo.test',
    coordinador: 'marcos@ejemplo.test',
    pendiente: 'julian@ejemplo.test',
    'sin-confirmar': 'sofia@ejemplo.test',
};

export async function abrirNavegador() {
    return chromium.launch({
        args: ['--autoplay-policy=no-user-gesture-required'],
    });
}

/**
 * Una pestaña nueva, con su propia sesión. Tema claro, castellano y sin service
 * worker, para que las capturas salgan siempre iguales.
 */
export async function pestania(navegador, dispositivo = COMPU) {
    const contexto = await navegador.newContext({
        ...dispositivo,
        colorScheme: 'light',
        locale: 'es-AR',
        serviceWorkers: 'block',
    });
    // Que no aparezca el aviso de instalar la app en las capturas.
    await contexto.addInitScript(() => {
        try {
            localStorage.setItem(
                'puya.avisoInstalar.cerradoEn',
                String(Date.now()),
            );
        } catch {
            // sin localStorage
        }
    });

    return contexto.newPage();
}

/** Entra por el formulario de login con una cuenta de ejemplo. */
export async function entrar(page, quien) {
    await page.goto(`${BASE}/login`);
    await page.fill('[data-test="login-email"]', CUENTAS[quien]);
    await page.fill('[data-test="login-password"]', clave());
    await Promise.all([
        page.waitForURL((url) => !url.pathname.startsWith('/login')),
        page.click('[data-test="login-entrar"]'),
    ]);
}

/** Navega y espera a que carguen las imágenes que están a la vista. */
export async function ir(page, path) {
    const respuesta = await page.goto(`${BASE}${path}`, {
        waitUntil: 'networkidle',
    });

    // Un 404 o un 500 no tiene que terminar en una captura ni en el PDF.
    if (!respuesta?.ok()) {
        throw new Error(`${path} respondió ${respuesta?.status()}`);
    }

    await page.waitForFunction(() =>
        [...document.images]
            .filter((img) => img.loading !== 'lazy')
            .every((img) => img.complete),
    );
}

/** Los ids de los datos de ejemplo, para armar las URLs. */
export function ids() {
    const salida = artisan([
        'tinker',
        '--execute',
        `echo json_encode([
            'albums' => App\\Models\\Album::pluck('id', 'titulo'),
            'playlists' => App\\Models\\Playlist::pluck('id', 'nombre'),
            'carpetas' => App\\Models\\Carpeta::pluck('id', 'nombre'),
            'scripts' => App\\Models\\Script::pluck('id', 'nombre'),
            'lugares' => App\\Models\\Lugar::pluck('id', 'nombre'),
            'usuarios' => App\\Models\\User::pluck('id', 'email'),
            'fuentes' => App\\Models\\Fuente::pluck('id', 'nombre'),
        ]);`,
    ]);

    return JSON.parse(salida.trim().split('\n').pop());
}
