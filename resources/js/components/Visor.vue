<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BarraDeTiempo from '@/components/reproductor/BarraDeTiempo.vue';
import { useReproductor } from '@/composables/useReproductor';
import { show as verAlbum } from '@/routes/albums';

/**
 * El visor del centro de la barra: qué suena, cuánto va y cuánto dura, y la
 * barra para adelantar. Sin nada en la cola muestra la marca.
 */
const { actual, trayendo } = useReproductor();
</script>

<template>
    <div
        class="h-14 min-w-0 flex-1 items-center gap-2 overflow-hidden rounded-md border bg-muted/40 shadow-inner md:mx-auto md:max-w-xl"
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

                <BarraDeTiempo />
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
