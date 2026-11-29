<script setup lang="ts">
import { Download, X } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { usePwaInstall } from '@/composables/usePwaInstall';

/**
 * «Instalá Puya»: una barra a modo de aviso, arriba del contenido, con una X
 * arriba a la derecha para cerrarla. Cerrada, no vuelve por un mes; el
 * «Instalar app» del menú queda siempre a mano.
 */
const { barraVisible, esIos, instalar, cerrarBarra } = usePwaInstall();
</script>

<template>
    <aside
        v-if="barraVisible"
        aria-label="Instalar la app"
        class="relative mx-4 mt-4 overflow-hidden rounded-xl bg-linear-to-r from-[#1F1530] via-[#3a1f45] to-[#6b2d5c] p-4 pr-12 text-white shadow-md md:mx-6"
        data-test="aviso-instalar"
    >
        <!-- Un brillo de la marca en la esquina, como un aviso. -->
        <div
            class="pointer-events-none absolute -top-10 -right-10 size-40 rounded-full bg-[#F2B544]/20 blur-2xl"
        />

        <button
            type="button"
            class="absolute top-2 right-2 flex size-9 items-center justify-center rounded-full text-white/70 transition hover:bg-white/15 hover:text-white"
            aria-label="Cerrar el aviso"
            title="Cerrar"
            data-test="cerrar-aviso-instalar"
            @click="cerrarBarra"
        >
            <X class="size-5" />
        </button>

        <div class="relative flex flex-wrap items-center gap-x-4 gap-y-3">
            <div
                class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-[#1F1530] ring-1 ring-white/15"
            >
                <AppLogoIcon class="size-9" />
            </div>

            <div class="min-w-0 flex-1 basis-56">
                <p class="font-semibold">Instalá Puya</p>
                <p class="text-sm text-white/75">
                    Abrila como una app, desde el inicio
                    {{ esIos ? 'del iPhone' : 'del celular o la compu' }}, con
                    los controles en la pantalla bloqueada.
                </p>
            </div>

            <Button
                size="sm"
                class="shrink-0 bg-[#F2B544] text-[#1F1530] hover:bg-[#f6c86e]"
                data-test="instalar"
                @click="instalar"
            >
                <Download class="size-4" />
                Instalar app
            </Button>
        </div>
    </aside>
</template>
