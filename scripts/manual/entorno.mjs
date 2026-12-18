/**
 * Lo común de los scripts del manual: el entorno aparte donde viven los datos de
 * ejemplo y el servidor que lo sirve.
 *
 * El manual NUNCA usa la base de desarrollo: todo corre contra `puya_manual` y
 * con los archivos en storage/app/manual (PUYA_DISCO_LOCAL). Las variables del
 * proceso le ganan al .env (phpdotenv es inmutable), y antes de tocar nada se
 * le pregunta a Laravel a qué base quedó conectado.
 */
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
export const BASE_DE_DATOS = 'puya_manual';
export const PUERTO = 8012;
export const BASE = `http://127.0.0.1:${PUERTO}`;
export const ARCHIVO_CLAVE = resolve(ROOT, 'storage/manual-clave');

const DISCO = resolve(ROOT, 'storage/app/manual').replaceAll('\\', '/');

/** El entorno del proceso de PHP: la base y el disco del manual, y nada de mails de verdad. */
export function entornoDelManual(extra = {}) {
    return {
        ...process.env,
        APP_ENV: 'local',
        APP_URL: BASE,
        DB_DATABASE: BASE_DE_DATOS,
        PUYA_DISCO_LOCAL: DISCO,
        MAIL_MAILER: 'log',
        QUEUE_CONNECTION: 'sync',
        ADMIN_EMAILS: '',
        // Para que el login muestre el botón de Google (nunca se lo toca).
        GOOGLE_CLIENT_ID: 'manual-de-uso',
        GOOGLE_CLIENT_SECRET: 'manual-de-uso',
        ...extra,
    };
}

/** Se niega a seguir si algo podría hacer que se use la base o los archivos de desarrollo. */
export function verificarEntornoLocal() {
    const env = readFileSync(resolve(ROOT, '.env'), 'utf8');

    if (!/^APP_ENV=local\s*$/m.test(env)) {
        throw new Error(
            'El .env no es APP_ENV=local: el manual se genera sólo en una copia local.',
        );
    }

    // Con la config cacheada, las variables del proceso no cuentan y se usaría la base de desarrollo.
    if (existsSync(resolve(ROOT, 'bootstrap/cache/config.php'))) {
        throw new Error(
            'La config está cacheada (bootstrap/cache/config.php): corré php artisan config:clear.',
        );
    }

    const base = artisan([
        'tinker',
        '--execute',
        'echo DB::connection()->getDatabaseName();',
    ])
        .trim()
        .split('\n')
        .pop();

    if (base !== BASE_DE_DATOS) {
        throw new Error(
            `Laravel quedó conectado a «${base}» y no a ${BASE_DE_DATOS}. No se sigue.`,
        );
    }
}

/** Corre artisan con el entorno del manual y devuelve lo que imprimió. */
export function artisan(args, extra = {}) {
    return execFileSync('php', ['artisan', ...args], {
        cwd: ROOT,
        env: entornoDelManual(extra),
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

/** La contraseña de las cuentas de ejemplo, que dejó `npm run manual:datos`. */
export function clave() {
    if (!existsSync(ARCHIVO_CLAVE)) {
        throw new Error(
            'Faltan los datos de ejemplo: corré npm run manual:datos.',
        );
    }

    return readFileSync(ARCHIVO_CLAVE, 'utf8').trim();
}

/**
 * Levanta el servidor de PHP del manual, corre `fn` y lo apaga, aunque `fn` falle.
 * Es el server.php de Laravel servido por `php -S`, no `artisan serve`, que no
 * le pasa todas las variables del entorno a PHP.
 */
export async function conServidor(fn) {
    verificarEntornoLocal();

    // server.php toma la carpeta pública del directorio actual, como `artisan serve`.
    const servidor = spawn(
        'php',
        [
            '-S',
            `127.0.0.1:${PUERTO}`,
            resolve(
                ROOT,
                'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
            ),
        ],
        {
            cwd: resolve(ROOT, 'public'),
            env: entornoDelManual(),
            stdio: 'ignore',
        },
    );

    try {
        for (let i = 0; ; i++) {
            try {
                const respuesta = await fetch(`${BASE}/login`);
                if (
                    respuesta.ok &&
                    (await respuesta.text()).includes('data-page')
                )
                    break;
            } catch {
                // todavía no levantó
            }
            if (i > 50)
                throw new Error(
                    `El servidor del manual no levantó en ${BASE}.`,
                );
            await new Promise((ok) => setTimeout(ok, 200));
        }

        return await fn();
    } finally {
        servidor.kill();
    }
}
