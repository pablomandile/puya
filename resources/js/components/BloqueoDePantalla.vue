<script setup lang="ts">
import { Lock } from '@lucide/vue';
import { useWakeLock } from '@vueuse/core';
import { nextTick, onBeforeUnmount, useTemplateRef, watch } from 'vue';
import DeslizarParaDesbloquear from '@/components/DeslizarParaDesbloquear.vue';
import { useBloqueo } from '@/composables/useBloqueo';

/**
 * El velo del bloqueo de pantalla. Mientras está puesto:
 *
 * - se traga los toques, los clics, la rueda y el menú contextual;
 * - todo lo demás del <body> queda `inert` (ni foco, ni Tab, ni Enter), y eso
 *   incluye los diálogos y los toasts, que viven teleportados al body;
 * - el teclado de la página no hace nada, salvo sobre el deslizador. Las
 *   teclas multimedia y los auriculares siguen andando: van por Media
 *   Session, no por keydown;
 * - la pantalla no se apaga sola (Wake Lock). useWakeLock lo vuelve a pedir
 *   cuando la pestaña vuelve a estar visible, porque el navegador lo suelta.
 */
const { bloqueada, desbloquear } = useBloqueo();
const velo = useTemplateRef<HTMLElement>('velo');
const deslizador =
    useTemplateRef<InstanceType<typeof DeslizarParaDesbloquear>>('deslizador');
const pantallaEncendida = useWakeLock();

let inertes: Element[] = [];

const inertarElResto = () => {
    inertes = [...document.body.children].filter(
        (el) => el !== velo.value && !el.hasAttribute('inert'),
    );
    inertes.forEach((el) => el.setAttribute('inert', ''));
};

const liberarElResto = () => {
    inertes.forEach((el) => el.removeAttribute('inert'));
    inertes = [];
};

/** Todas las teclas mueren acá, salvo las que van al deslizador. */
const tragarTeclas = (e: KeyboardEvent) => {
    // Tab no saca el foco de la manija, que es lo único que se puede usar (y si
    // algo se lo había sacado, lo devuelve).
    if (e.key === 'Tab') {
        e.preventDefault();
        e.stopImmediatePropagation();
        deslizador.value?.enfocar();

        return;
    }

    if (e.target instanceof Node && velo.value?.contains(e.target)) {
        return;
    }

    e.preventDefault();
    e.stopImmediatePropagation();
};

const prender = async () => {
    await nextTick();
    inertarElResto();
    window.addEventListener('keydown', tragarTeclas, true);
    (document.activeElement as HTMLElement | null)?.blur();
    deslizador.value?.enfocar();

    if (pantallaEncendida.isSupported.value) {
        pantallaEncendida.request('screen').catch(() => {});
    }
};

const apagar = () => {
    liberarElResto();
    window.removeEventListener('keydown', tragarTeclas, true);
    pantallaEncendida.release().catch(() => {});
};

watch(bloqueada, (b) => (b ? prender() : apagar()));

onBeforeUnmount(apagar);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-200"
            leave-active-class="transition-opacity duration-200"
        >
            <div
                v-if="bloqueada"
                ref="velo"
                role="dialog"
                aria-modal="true"
                aria-label="Pantalla bloqueada"
                class="fixed inset-0 z-100 flex touch-none flex-col items-center justify-end gap-10 bg-black/60 px-6 pt-[max(1.5rem,env(safe-area-inset-top))] pb-[max(3rem,calc(env(safe-area-inset-bottom)+2rem))] text-white backdrop-blur-[1px] select-none md:justify-center md:pb-0"
                data-test="velo-bloqueo"
                @pointerdown.self.prevent
                @click.self.prevent
                @contextmenu.prevent
                @wheel.prevent
                @touchmove.prevent
            >
                <div
                    class="flex flex-1 flex-col items-center justify-center gap-3 drop-shadow md:flex-none"
                    aria-hidden="true"
                >
                    <span
                        class="flex size-20 items-center justify-center rounded-full border border-white/25 bg-white/10 backdrop-blur-md"
                    >
                        <Lock class="size-9" />
                    </span>
                    <p class="text-lg font-semibold">Pantalla bloqueada</p>
                </div>
                <DeslizarParaDesbloquear
                    ref="deslizador"
                    @desbloquear="desbloquear()"
                />
            </div>
        </Transition>
    </Teleport>
</template>
