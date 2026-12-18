import { router } from '@inertiajs/vue3';

/**
 * Lo que se borra del navegador al cerrar sesión, antes de que salga el pedido.
 *
 * - Las páginas que Inertia tiene en memoria (prefetch y caché).
 * - La clave con la que se cifró el historial: así «Atrás» ya no muestra lo de
 *   antes (config/inertia.php, history.encrypt).
 * - La copia de «En este dispositivo» que guarda el service worker para abrirla
 *   sin conexión: trae el nombre, el email y las playlists. El audio guardado
 *   queda: sin sesión no se puede usar desde la app.
 */
export function olvidarSesion(): void {
    router.flushAll();
    router.clearHistory();

    navigator.serviceWorker?.controller?.postMessage({
        tipo: 'olvidar-sesion',
    });
}
