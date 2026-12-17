import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        // Un aviso largo (como el de «la ven solo vos y los administradores»)
        // necesita más tiempo en pantalla que los tres segundos de siempre.
        toast[data.type](data.message, {
            duration: data.message.length > 90 ? 9000 : undefined,
        });
    });
}
