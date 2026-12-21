<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    Loader2,
    Lock,
    Pause,
    Play,
    Repeat,
    Repeat1,
    Search,
    SkipBack,
    SkipForward,
    Volume1,
    Volume2,
    VolumeX,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import Buscador from '@/components/Buscador.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import Visor from '@/components/Visor.vue';
import { useBloqueo } from '@/composables/useBloqueo';
import { useReproductor } from '@/composables/useReproductor';
import { buscar, inicio } from '@/routes';

/**
 * La barra de arriba, como en un reproductor de escritorio: los controles a la
 * izquierda, el visor en el centro y el buscador a la derecha.
 *
 * En el celular los controles y el visor no entran: se van a la barra fija de
 * abajo (ReproductorMovil) y acá quedan el menú, la marca y buscar.
 */
const {
    actual,
    sonando,
    trayendo,
    volumen,
    silenciado,
    repetir,
    alternar,
    siguiente,
    anterior,
    cambiarRepetir,
} = useReproductor();
const { bloquear } = useBloqueo();

const textoRepetir = computed(
    () =>
        ({
            no: 'Repetir: no',
            lista: 'Repetir: la lista',
            tema: 'Repetir: el tema',
        })[repetir.value],
);

const iconoVolumen = computed(() =>
    silenciado.value || volumen.value === 0
        ? VolumeX
        : volumen.value < 0.5
          ? Volume1
          : Volume2,
);

/** La barra espaciadora pausa y sigue, salvo que se esté escribiendo o sobre un botón. */
const teclas = (e: KeyboardEvent) => {
    const destino = e.target as HTMLElement | null;

    if (
        e.code !== 'Space' ||
        e.repeat ||
        destino?.closest(
            'input, textarea, select, button, a, [role="slider"], [contenteditable="true"]',
        )
    ) {
        return;
    }

    if (actual.value) {
        e.preventDefault();
        alternar();
    }
};

onMounted(() => window.addEventListener('keydown', teclas));
onBeforeUnmount(() => window.removeEventListener('keydown', teclas));
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-2 border-b bg-background/95 px-2 backdrop-blur supports-backdrop-filter:bg-background/80 sm:gap-3 sm:px-3"
    >
        <SidebarTrigger class="shrink-0" />

        <Link
            :href="inicio()"
            class="flex min-w-0 flex-1 items-center gap-2 md:hidden"
        >
            <AppLogoIcon class="size-7 shrink-0" />
            <span class="truncate font-semibold">Puya</span>
        </Link>

        <div
            class="hidden shrink-0 items-center md:flex"
            role="group"
            aria-label="Reproducción"
        >
            <Button
                size="icon"
                variant="ghost"
                class="size-9"
                aria-label="Anterior"
                :disabled="!actual"
                @click="anterior()"
            >
                <SkipBack class="size-4 fill-current" />
            </Button>
            <Button
                size="icon"
                variant="ghost"
                class="size-10"
                :aria-label="sonando ? 'Pausa' : 'Reproducir'"
                :disabled="!actual || trayendo"
                data-test="play"
                @click="alternar()"
            >
                <Loader2 v-if="trayendo" class="size-5 animate-spin" />
                <Pause v-else-if="sonando" class="size-5 fill-current" />
                <Play v-else class="size-5 fill-current" />
            </Button>
            <Button
                size="icon"
                variant="ghost"
                class="size-9"
                aria-label="Siguiente"
                :disabled="!actual"
                @click="siguiente()"
            >
                <SkipForward class="size-4 fill-current" />
            </Button>
        </div>

        <div class="hidden shrink-0 items-center gap-1 lg:flex">
            <Button
                size="icon"
                variant="ghost"
                class="size-8"
                :aria-label="silenciado ? 'Activar el sonido' : 'Silenciar'"
                @click="silenciado = !silenciado"
            >
                <component :is="iconoVolumen" class="size-4" />
            </Button>
            <input
                v-model.number="volumen"
                type="range"
                min="0"
                max="1"
                step="0.01"
                aria-label="Volumen"
                class="h-1 w-20 cursor-pointer accent-foreground"
                @input="silenciado = false"
            />
        </div>

        <Visor class="hidden md:flex" />

        <!-- Prendido, relleno: con un gris apenas distinto no se veía en modo oscuro. -->
        <Button
            size="icon"
            :variant="repetir !== 'no' ? 'default' : 'ghost'"
            class="hidden size-9 shrink-0 md:inline-flex"
            :aria-label="textoRepetir"
            :title="textoRepetir"
            :aria-pressed="repetir !== 'no'"
            data-test="repetir"
            @click="cambiarRepetir()"
        >
            <Repeat1 v-if="repetir === 'tema'" class="size-4" />
            <Repeat v-else class="size-4" />
        </Button>

        <Button
            size="icon"
            variant="ghost"
            class="size-10 shrink-0 md:size-9"
            aria-label="Bloquear la pantalla"
            title="Bloquear la pantalla (contra toques accidentales)"
            data-test="bloquear"
            @click="bloquear()"
        >
            <Lock class="size-4" />
        </Button>

        <Buscador con-atajo class="hidden w-44 shrink-0 lg:block xl:w-56" />
        <Button
            size="icon"
            variant="ghost"
            class="size-10 shrink-0 lg:hidden"
            as-child
        >
            <Link :href="buscar()" aria-label="Buscar">
                <Search class="size-4" />
            </Link>
        </Button>
    </header>
</template>
