<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useReproductor } from '@/composables/useReproductor';
import { duracion as formatear } from '@/lib/formato';
import { show as verAlbum } from '@/routes/albums';

/**
 * El visor del centro de la barra: qué suena, cuánto va y cuánto dura, y la
 * barra para adelantar. Sin nada en la cola muestra la marca.
 */
const { actual, transcurrido, duracion, trayendo, esperando, adelantar } =
    useReproductor();

/** Mientras se arrastra la barra, el tiempo sigue al dedo y no al audio. */
const arrastrando = ref<number | null>(null);
const posicion = computed(() => arrastrando.value ?? transcurrido.value);
const total = computed(() => duracion.value ?? 0);
const avance = computed(() =>
    total.value > 0 ? Math.min(100, (posicion.value / total.value) * 100) : 0,
);

const alArrastrar = (e: Event) => {
    arrastrando.value = Number((e.target as HTMLInputElement).value);
};

const alSoltar = (e: Event) => {
    adelantar(Number((e.target as HTMLInputElement).value));
    arrastrando.value = null;
};
</script>

<template>
    <div
        class="flex h-14 min-w-0 flex-1 items-center gap-2 overflow-hidden rounded-md border bg-muted/40 shadow-inner md:mx-auto md:max-w-xl"
        data-test="visor"
    >
        <template v-if="actual">
            <Link
                :href="verAlbum(actual.album.id)"
                class="size-14 shrink-0 border-r bg-muted"
                :aria-label="`Ir al álbum ${actual.album.titulo}`"
            >
                <img
                    v-if="actual.album.portada"
                    :src="actual.album.portada"
                    alt=""
                    class="size-full object-cover"
                />
                <AppLogoIcon
                    v-else
                    class="m-auto size-full p-3 text-muted-foreground/50"
                />
            </Link>

            <div class="flex min-w-0 flex-1 flex-col justify-center pr-3">
                <p
                    class="truncate text-center text-sm leading-tight font-medium"
                    :title="actual.titulo"
                    data-test="visor-titulo"
                >
                    {{ actual.titulo }}
                </p>
                <p
                    class="truncate text-center text-xs leading-tight text-muted-foreground"
                    aria-live="polite"
                >
                    <template v-if="trayendo">
                        <Loader2
                            class="-mt-0.5 mr-1 inline size-3 animate-spin"
                        />Trayendo de la nube…
                    </template>
                    <template v-else>
                        {{ actual.interprete ?? 'Intérprete desconocido' }} —
                        {{ actual.album.titulo }}
                    </template>
                </p>

                <div class="mt-0.5 flex items-center gap-2">
                    <span
                        class="hidden w-9 shrink-0 text-right text-[11px] text-muted-foreground tabular-nums sm:inline"
                        data-test="transcurrido"
                        >{{ formatear(posicion) }}</span
                    >
                    <div class="relative flex h-3 flex-1 items-center">
                        <div
                            class="pointer-events-none absolute inset-x-0 h-1 overflow-hidden rounded-full bg-foreground/15"
                        >
                            <div
                                class="h-full bg-foreground/70"
                                :class="{ 'animate-pulse': esperando }"
                                :style="{ width: `${avance}%` }"
                            />
                        </div>
                        <input
                            type="range"
                            min="0"
                            :max="Math.max(total, 1)"
                            step="1"
                            :value="posicion"
                            :disabled="!total || trayendo"
                            aria-label="Posición en el tema"
                            :aria-valuetext="`${formatear(posicion)} de ${formatear(total)}`"
                            class="absolute inset-0 w-full cursor-pointer opacity-0 disabled:cursor-default"
                            @input="alArrastrar"
                            @change="alSoltar"
                        />
                    </div>
                    <span
                        class="hidden w-9 shrink-0 text-[11px] text-muted-foreground tabular-nums sm:inline"
                        data-test="duracion"
                        >{{ formatear(duracion) }}</span
                    >
                </div>
            </div>
        </template>

        <div v-else class="flex flex-1 items-center justify-center gap-2">
            <AppLogoIcon class="size-7 shrink-0 text-muted-foreground/70" />
            <span
                class="hidden truncate text-sm font-medium tracking-wide text-muted-foreground sm:inline"
            >
                Puya
            </span>
        </div>
    </div>
</template>
