<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Pause, Play, Search, SkipBack, SkipForward } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Buscador from '@/components/Buscador.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { buscar } from '@/routes';

/**
 * La barra de arriba, como en un reproductor de escritorio: los controles a la
 * izquierda, el visor en el centro y el buscador a la derecha.
 *
 * Los controles y el visor todavía no tienen a quién mandar: el reproductor
 * llega en el paso siguiente. Mientras tanto el visor muestra la marca.
 */
const sonando = false;
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-2 border-b bg-background/95 px-2 backdrop-blur supports-backdrop-filter:bg-background/80 sm:gap-3 sm:px-3"
    >
        <SidebarTrigger class="shrink-0" />

        <div
            class="flex shrink-0 items-center"
            role="group"
            aria-label="Reproducción"
        >
            <Button
                size="icon"
                variant="ghost"
                class="hidden size-9 sm:inline-flex"
                aria-label="Anterior"
                disabled
            >
                <SkipBack class="size-4 fill-current" />
            </Button>
            <Button
                size="icon"
                variant="ghost"
                class="size-10"
                :aria-label="sonando ? 'Pausa' : 'Reproducir'"
                disabled
            >
                <Pause v-if="sonando" class="size-5 fill-current" />
                <Play v-else class="size-5 fill-current" />
            </Button>
            <Button
                size="icon"
                variant="ghost"
                class="hidden size-9 sm:inline-flex"
                aria-label="Siguiente"
                disabled
            >
                <SkipForward class="size-4 fill-current" />
            </Button>
        </div>

        <!-- El visor. -->
        <div
            class="flex h-12 min-w-0 flex-1 items-center justify-center gap-2 rounded-md border bg-muted/40 px-3 shadow-inner md:mx-auto md:max-w-xl"
            aria-live="polite"
            data-test="visor"
        >
            <AppLogoIcon class="size-7 shrink-0 text-muted-foreground/70" />
            <span
                class="hidden truncate text-sm font-medium tracking-wide text-muted-foreground sm:inline"
            >
                Puya
            </span>
        </div>

        <Buscador con-atajo class="hidden w-44 shrink-0 sm:block lg:w-60" />
        <Button
            size="icon"
            variant="ghost"
            class="size-9 shrink-0 sm:hidden"
            as-child
        >
            <Link :href="buscar()" aria-label="Buscar">
                <Search class="size-4" />
            </Link>
        </Button>
    </header>
</template>
