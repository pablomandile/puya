/*
 * Service worker de Puya. Portado de dharmify, con lo que costó aprender ahí.
 *
 * Reglas:
 * - Cache-first SÓLO para URLs con hash de contenido (/build/…). Cualquier URL
 *   fija va a la red, o queda congelada para siempre.
 * - El audio guardado en el dispositivo se sirve de la caché armando el 206 a
 *   mano: una entrada de caché siempre devuelve el archivo entero con 200, y
 *   sin 206 el audio suena pero no se puede adelantar.
 * - «En este dispositivo» tiene que abrir sin conexión: es la única página que
 *   se guarda, con sus assets.
 *
 * Se registra como /sw.js?v=N (app.ts) y el .htaccess lo manda con no-cache:
 * el CDN de Hostinger cachea 7 días las URLs fijas, y un service worker viejo
 * servido por el CDN congela todo lo demás.
 */
const CACHE_APP = 'puya-app-v1';

// Sin versión, a propósito: un deploy no puede borrar lo que el admin bajó.
// Tiene que ser el mismo nombre que en useOffline.ts.
const CACHE_AUDIO = 'puya-audio-v1';

const SIN_CONEXION = '/sin-conexion';
const DISPOSITIVO = '/dispositivo';
// La versión JSON de la página (la que pide Inertia al navegar dentro de la app).
const DISPOSITIVO_JSON = '/dispositivo?__inertia';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_APP)
            .then((cache) => cache.add(SIN_CONEXION))
            .catch(() => {}),
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((claves) =>
                Promise.all(
                    claves
                        // Por prefijo: la caché del audio no se toca nunca.
                        .filter(
                            (c) => c.startsWith('puya-app-') && c !== CACHE_APP,
                        )
                        .map((c) => caches.delete(c)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

/** El audio guardado, con su 206. Si no está guardado, va al servidor. */
async function servirAudio(request) {
    const cache = await caches.open(CACHE_AUDIO);
    const guardado = await cache.match(request.url, { ignoreSearch: true });

    if (!guardado) {
        return fetch(request);
    }

    const blob = await guardado.blob();
    const tipo = guardado.headers.get('Content-Type') || 'audio/mpeg';
    const rango = request.headers.get('range');

    if (!rango) {
        return new Response(blob, {
            status: 200,
            headers: {
                'Content-Type': tipo,
                'Content-Length': String(blob.size),
                'Accept-Ranges': 'bytes',
            },
        });
    }

    const m = /bytes=(\d*)-(\d*)/.exec(rango);
    let inicio = m && m[1] !== '' ? parseInt(m[1], 10) : 0;
    let fin =
        m && m[2] !== ''
            ? Math.min(parseInt(m[2], 10), blob.size - 1)
            : blob.size - 1;

    if (m && m[1] === '' && m[2] !== '') {
        // "bytes=-500": los últimos N.
        inicio = Math.max(0, blob.size - parseInt(m[2], 10));
        fin = blob.size - 1;
    }

    if (inicio >= blob.size || inicio > fin) {
        return new Response(null, {
            status: 416,
            headers: { 'Content-Range': `bytes */${blob.size}` },
        });
    }

    // slice() no carga el archivo en memoria: es una vista del blob.
    const trozo = blob.slice(inicio, fin + 1);

    return new Response(trozo, {
        status: 206,
        headers: {
            'Content-Type': tipo,
            'Content-Length': String(trozo.size),
            'Content-Range': `bytes ${inicio}-${fin}/${blob.size}`,
            'Accept-Ranges': 'bytes',
        },
    });
}

/**
 * Guarda la página «En este dispositivo» y todos los assets que referencia
 * (/build/…): el HTML de arranque trae el JS de la app y el de esa página.
 * Sin los assets, el HTML guardado no serviría de nada sin conexión.
 */
async function guardarLaPagina(respuesta) {
    const cache = await caches.open(CACHE_APP);
    const html = await respuesta.clone().text();
    const assets = [
        ...new Set(
            [...html.matchAll(/(?:src|href)="([^"]*\/build\/[^"]+)"/g)].map(
                (m) => m[1],
            ),
        ),
    ];

    await cache.put(DISPOSITIVO, respuesta);
    await Promise.all(
        assets.map(async (url) => {
            if (!(await cache.match(url))) {
                await cache.add(url).catch(() => {});
            }
        }),
    );
}

async function paginaSinConexion() {
    return (
        (await caches.match(DISPOSITIVO)) ||
        (await caches.match(SIN_CONEXION)) ||
        new Response('Sin conexión', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        })
    );
}

/**
 * Lo que trae datos de la cuenta (nombre, email, playlists) y no tiene que
 * quedar en el navegador sin sesión. El audio no se toca: sin sesión no se
 * puede usar desde la app, y volver a bajarlo es caro.
 */
async function olvidarSesion() {
    const cache = await caches.open(CACHE_APP);
    await Promise.all([
        cache.delete(DISPOSITIVO),
        cache.delete(DISPOSITIVO_JSON),
    ]);
}

// Lo manda la app al cerrar sesión (lib/cerrarSesion.ts).
self.addEventListener('message', (event) => {
    if (event.data?.tipo === 'olvidar-sesion') {
        event.waitUntil(olvidarSesion());
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // El audio: de la caché si está guardado, con su 206.
    if (/^\/pistas\/\d+\/audio$/.test(url.pathname)) {
        event.respondWith(servirAudio(request));
        return;
    }

    // Las carátulas llevan ?v= con la fecha: si cambian, cambia la URL. Las
    // de lo guardado están en la caché del audio.
    if (/^\/albums\/\d+\/portada$/.test(url.pathname)) {
        event.respondWith(
            caches.match(request).then((c) => c || fetch(request)),
        );
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(request).then(
                (c) =>
                    c ||
                    fetch(request).then((r) => {
                        if (r.ok) {
                            const copia = r.clone();
                            caches
                                .open(CACHE_APP)
                                .then((cache) => cache.put(request, copia))
                                .catch(() => {});
                        }
                        return r;
                    }),
            ),
        );
        return;
    }

    const esInertia = request.headers.get('x-inertia') === 'true';

    // «En este dispositivo»: de la red y, si no hay, la copia guardada.
    if (url.pathname === DISPOSITIVO) {
        event.respondWith(
            fetch(request)
                .then((r) => {
                    const html = (r.headers.get('content-type') || '').includes(
                        'text/html',
                    );

                    // Sin sesión el servidor la manda al login: lo guardado
                    // ya no es de nadie que esté adentro.
                    if (r.redirected) {
                        event.waitUntil(olvidarSesion());
                    }

                    if (r.status === 200 && !r.redirected) {
                        if (esInertia) {
                            const copia = r.clone();
                            caches
                                .open(CACHE_APP)
                                .then((c) => c.put(DISPOSITIVO_JSON, copia))
                                .catch(() => {});
                        } else if (html) {
                            event.waitUntil(guardarLaPagina(r.clone()));
                        }
                    }

                    return r;
                })
                .catch(async () =>
                    esInertia
                        ? (await caches.match(DISPOSITIVO_JSON)) ||
                          Response.error()
                        : paginaSinConexion(),
                ),
        );
        return;
    }

    // Cualquier otra navegación sin conexión: lo guardado en este dispositivo
    // (si es un admin que guardó algo) o el cartel de «sin conexión».
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(paginaSinConexion));
    }

    // Todo lo demás (XHR de Inertia, íconos, el estado de la nube) va a la red
    // sin tocar: el estado del servidor nunca se cachea.
});
