<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ChevronDown,
    Hourglass,
    Loader2,
    Lock,
    Pause,
    Play,
    Repeat,
    Repeat1,
    SkipBack,
    SkipForward,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BarraDeTiempo from '@/components/reproductor/BarraDeTiempo.vue';
import { useBloqueo } from '@/composables/useBloqueo';
import { useReproductor } from '@/composables/useReproductor';
import { duracion as formatear } from '@/lib/formato';
import { show as verAlbum } from '@/routes/albums';

/**
 * El reproductor en el celular: una barra fija abajo (carátula, título, play
 * y siguiente) que al tocarla se expande a pantalla completa, con la carátula
 * grande, la barra para adelantar y todos los controles.
 *
 * Sólo debajo de md: en la compu manda la barra de arriba.
 *
 * Durante una pausa de la playlist muestra cuánto falta y qué sigue.
 */
const {
    actual,
    cancion,
    pausa,
    despues,
    sonando,
    trayendo,
    transcurrido,
    duracion,
    repetir,
    alternar,
    siguiente,
    anterior,
    cambiarRepetir,
} = useReproductor();
const { bloquear } = useBloqueo();

const expandido = ref(false);

const faltan = computed(() =>
    pausa.value
        ? formatear(Math.ceil(pausa.value.duracion - transcurrido.value))
        : '',
);
const textoDespues = computed(() =>
    despues.value
        ? `Después: ${despues.value.titulo}${despues.value.interprete ? ` — ${despues.value.interprete}` : ''}`
        : 'Es el final de la lista',
);

const avance = computed(() =>
    duracion.value
        ? Math.min(100, (transcurrido.value / duracion.value) * 100)
        : 0,
);

const textoRepetir = computed(
    () =>
        ({
            no: 'Repetir: no',
            lista: 'Repetir: la lista',
            tema: 'Repetir: el tema',
        })[repetir.value],
);

/*
 * Navegar cierra el reproductor expandido: en una SPA nada se desmonta solo, y
 * quedaría tapando la página nueva (ver la skill overlays-al-navegar).
 */
let dejarDeEscuchar: (() => void) | undefined;
const alTeclear = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
        expandido.value = false;
    }
};

onMounted(() => {
    dejarDeEscuchar = router.on('start', () => (expandido.value = false));
    window.addEventListener('keydown', alTeclear);
});

onBeforeUnmount(() => {
    dejarDeEscuchar?.();
    window.removeEventListener('keydown', alTeclear);
});

// Si se vacía la cola (no debería), que no quede un panel vacío.
watch(actual, (a) => !a && (expandido.value = false));
</script>

<template>
    <!-- La barra de abajo. -->
    <div
        v-if="actual"
        class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
        data-test="reproductor-movil"
    >
        <div class="h-0.5 bg-foreground/10">
            <div
                class="h-full bg-foreground/70"
                :style="{ width: `${avance}%` }"
            />
        </div>
        <div class="flex h-16 items-center gap-2 pr-1 pl-2">
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-3 text-left"
                aria-label="Abrir el reproductor"
                data-test="expandir-reproductor"
                @click="expandido = true"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded bg-muted"
                >
                    <Hourglass
                        v-if="pausa"
                        class="size-5 text-muted-foreground"
                    />
                    <img
                        v-else-if="cancion?.album.portada"
                        :src="cancion.album.portada"
                        alt=""
                        class="size-full object-cover"
                    />
                    <AppLogoIcon v-else class="size-full p-2 opacity-60" />
                </span>
                <span v-if="pausa" class="min-w-0">
                    <span
                        class="block truncate text-sm font-medium tabular-nums"
                        >Pausa · faltan {{ faltan }}</span
                    >
                    <!-- La nota de la pausa, si tiene; si no, qué sigue. -->
                    <span
                        class="block truncate text-xs text-muted-foreground"
                        :class="{ italic: pausa.nota }"
                        data-test="movil-despues"
                        >{{ pausa.nota ?? textoDespues }}</span
                    >
                </span>
                <span v-else-if="cancion" class="min-w-0">
                    <span class="block truncate text-sm font-medium"
                        >{{ cancion.titulo
                        }}<template v-if="cancion.parte">
                            · Parte {{ cancion.parte }}</template
                        ></span
                    >
                    <span class="block truncate text-xs text-muted-foreground">
                        <template v-if="trayendo"
                            >Trayendo de la nube…</template
                        >
                        <template v-else>{{
                            cancion.interprete ?? cancion.album.titulo
                        }}</template>
                    </span>
                </span>
            </button>
            <button
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-full disabled:opacity-50"
                :aria-label="sonando ? 'Pausa' : 'Reproducir'"
                :disabled="trayendo"
                data-test="play-movil"
                @click="alternar()"
            >
                <Loader2 v-if="trayendo" class="size-6 animate-spin" />
                <Pause v-else-if="sonando" class="size-6 fill-current" />
                <Play v-else class="size-6 fill-current" />
            </button>
            <button
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-full"
                aria-label="Siguiente"
                @click="siguiente()"
            >
                <SkipForward class="size-5 fill-current" />
            </button>
        </div>
    </div>

    <!-- Expandido: a pantalla completa. -->
    <Transition
        enter-from-class="translate-y-full"
        leave-to-class="translate-y-full"
        enter-active-class="transition-transform duration-200 ease-out"
        leave-active-class="transition-transform duration-150 ease-in"
    >
        <div
            v-if="actual && expandido"
            role="dialog"
            aria-modal="true"
            aria-label="Reproductor"
            class="fixed inset-0 z-40 flex flex-col overflow-y-auto bg-background px-6 pt-[max(1rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))] md:hidden"
            data-test="reproductor-expandido"
        >
            <div class="flex items-center justify-between">
                <button
                    type="button"
                    class="-ml-2 flex size-11 items-center justify-center rounded-full"
                    aria-label="Cerrar el reproductor"
                    data-test="cerrar-reproductor"
                    @click="expandido = false"
                >
                    <ChevronDown class="size-7" />
                </button>
                <p
                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Reproduciendo
                </p>
                <button
                    type="button"
                    class="-mr-2 flex size-11 items-center justify-center rounded-full"
                    aria-label="Bloquear la pantalla"
                    data-test="bloquear-movil"
                    @click="bloquear()"
                >
                    <Lock class="size-5" />
                </button>
            </div>

            <div class="mx-auto my-6 w-full max-w-sm flex-1 content-center">
                <div
                    class="flex aspect-square w-full items-center justify-center overflow-hidden rounded-xl bg-muted shadow-lg"
                >
                    <Hourglass
                        v-if="pausa"
                        class="size-1/3 text-muted-foreground/60"
                        stroke-width="1.25"
                    />
                    <img
                        v-else-if="cancion?.album.portada"
                        :src="cancion.album.portada"
                        alt=""
                        class="size-full object-cover"
                    />
                    <AppLogoIcon v-else class="size-full p-16 opacity-50" />
                </div>
            </div>

            <div class="mx-auto w-full max-w-sm space-y-6">
                <div v-if="pausa" class="min-w-0">
                    <p
                        class="text-xl font-bold tabular-nums"
                        data-test="titulo-expandido"
                    >
                        Pausa · faltan {{ faltan }}
                    </p>
                    <p
                        v-if="pausa.nota"
                        class="mt-1 wrap-anywhere italic"
                        data-test="nota-expandido"
                    >
                        {{ pausa.nota }}
                    </p>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ textoDespues }}
                    </p>
                </div>
                <div v-else-if="cancion" class="min-w-0">
                    <p
                        class="text-xl font-bold wrap-anywhere"
                        data-test="titulo-expandido"
                    >
                        {{ cancion.titulo }}
                        <span
                            v-if="cancion.parte"
                            class="font-normal text-muted-foreground"
                            >· Parte {{ cancion.parte }}</span
                        >
                    </p>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ cancion.interprete ?? 'Intérprete desconocido' }}
                    </p>
                    <Link
                        :href="verAlbum(cancion.album.id)"
                        class="text-sm wrap-anywhere text-muted-foreground underline-offset-2 hover:underline"
                    >
                        {{ cancion.album.titulo }}
                    </Link>
                    <p
                        v-if="trayendo"
                        class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        <Loader2 class="size-4 animate-spin" />
                        Trayendo de la nube…
                    </p>
                </div>

                <BarraDeTiempo apilada />

                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        class="flex size-11 items-center justify-center rounded-full"
                        :class="
                            repetir !== 'no'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-label="textoRepetir"
                        :aria-pressed="repetir !== 'no'"
                        @click="cambiarRepetir()"
                    >
                        <Repeat1 v-if="repetir === 'tema'" class="size-5" />
                        <Repeat v-else class="size-5" />
                    </button>
                    <button
                        type="button"
                        class="flex size-14 items-center justify-center rounded-full"
                        aria-label="Anterior"
                        @click="anterior()"
                    >
                        <SkipBack class="size-7 fill-current" />
                    </button>
                    <button
                        type="button"
                        class="flex size-18 items-center justify-center rounded-full bg-foreground text-background disabled:opacity-50"
                        :aria-label="sonando ? 'Pausa' : 'Reproducir'"
                        :disabled="trayendo"
                        @click="alternar()"
                    >
                        <Loader2 v-if="trayendo" class="size-8 animate-spin" />
                        <Pause
                            v-else-if="sonando"
                            class="size-8 fill-current"
                        />
                        <Play v-else class="ml-1 size-8 fill-current" />
                    </button>
                    <button
                        type="button"
                        class="flex size-14 items-center justify-center rounded-full"
                        aria-label="Siguiente"
                        @click="siguiente()"
                    >
                        <SkipForward class="size-7 fill-current" />
                    </button>
                    <span class="size-11" />
                </div>
            </div>
        </div>
    </Transition>
</template>
