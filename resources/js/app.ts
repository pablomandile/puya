import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';

const appName = import.meta.env.VITE_APP_NAME || 'Puya';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

/*
 * Sin conexión, navegar dentro de la app no puede: que se entienda por qué
 * no pasa nada. Lo guardado en el dispositivo se sigue escuchando.
 */
router.on('networkError', (event) => {
    // Ya se avisó: que Inertia no lo relance como un error sin capturar.
    event.preventDefault();
    toast.error(
        'Sin conexión. Lo guardado en este dispositivo se puede escuchar igual.',
    );
});

/*
 * El service worker: sirve el audio guardado en el dispositivo (con su 206) y
 * deja abrir «En este dispositivo» sin conexión.
 *
 * Con ?v=: el CDN de Hostinger cachea 7 días las URLs fijas, y una URL que
 * ningún nodo vio sale del servidor. El .htaccess ya lo manda con no-cache, así
 * que este número no hace falta subirlo en cada cambio del sw.js.
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js?v=1').catch(() => {});
    });
}
