import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type {
    ResumenCarpeta,
    ResumenPlaylist,
    ResumenScript,
} from '@/types/catalogo';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            /** Las de la barra lateral: las mías primero. */
            playlists: ResumenPlaylist[];
            carpetas: ResumenCarpeta[];
            /** Los scripts de la barra lateral: todos los ven. */
            scripts: ResumenScript[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}

/** El evento de «instalar app» de Chrome (no está en lib.dom). */
export interface BeforeInstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

declare global {
    interface Window {
        /** Lo deja el script del <head> de app.blade.php. */
        __pwaInstall?: {
            prompt: BeforeInstallPromptEvent | null;
            installed: boolean;
        };
    }
}
