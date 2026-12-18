<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Hourglass, Loader2 } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BarraDeTiempo from '@/components/reproductor/BarraDeTiempo.vue';
import { useReproductor } from '@/composables/useReproductor';
import { duracion as formatear } from '@/lib/formato';
import { show as verAlbum } from '@/routes/albums';

/**
 * El visor del centro de la barra: qué suena, cuánto va y cuánto dura, y la
 * barra para adelantar. Sin nada en la cola muestra la marca.
 *
 * Durante una pausa de la playlist: cuánto falta y su nota o, si no tiene,
 * qué sigue.
 */
const { cancion, pausa, despues, trayendo, transcurrido } = useReproductor();
</script>

<template>
    <div
        class="h-14 min-w-0 flex-1 items-center gap-2 overflow-hidden rounded-md border bg-muted/40 shadow-inner md:mx-auto md:max-w-xl"
        data-test="visor"
    >
        <template v-if="pausa">
            <div
                class="flex size-14 shrink-0 items-center justify-center border-r bg-muted text-muted-foreground"
            >
                <Hourglass class="size-6" />
            </div>

            <div class="flex min-w-0 flex-1 flex-col justify-center pr-3">
                <p
                    class="truncate text-center text-sm leading-tight font-medium tabular-nums"
                    data-test="visor-titulo"
                >
                    Pausa · faltan
                    {{ formatear(Math.ceil(pausa.duracion - transcurrido)) }}
                </p>
                <!-- La nota de la pausa, si tiene; si no, qué sigue. -->
                <p
                    v-if="pausa.nota"
                    class="truncate text-center text-xs leading-tight text-muted-foreground italic"
                    :title="
                        despues
                            ? `${pausa.nota} · Después: ${despues.titulo}`
                            : pausa.nota
                    "
                    data-test="visor-nota"
                >
                    {{ pausa.nota }}
                </p>
                <p
                    v-else
                    class="truncate text-center text-xs leading-tight text-muted-foreground"
                    data-test="visor-despues"
                >
                    <template v-if="despues">
                        Después: {{ despues.titulo
                        }}<template v-if="despues.interprete">
                            — {{ despues.interprete }}</template
                        >
                    </template>
                    <template v-else>Es el final de la lista</template>
                </p>

                <BarraDeTiempo />
            </div>
        </template>

        <template v-else-if="cancion">
            <Link
                :href="verAlbum(cancion.album.id)"
                class="size-14 shrink-0 border-r bg-muted"
                :aria-label="`Ir al álbum ${cancion.album.titulo}`"
            >
                <img
                    v-if="cancion.album.portada"
                    :src="cancion.album.portada"
                    alt=""
                    class="size-full object-cover"
                />
                <AppLogoIcon v-else class="m-auto size-full p-3 opacity-60" />
            </Link>

            <div class="flex min-w-0 flex-1 flex-col justify-center pr-3">
                <p
                    class="truncate text-center text-sm leading-tight font-medium"
                    :title="cancion.titulo"
                    data-test="visor-titulo"
                >
                    {{ cancion.titulo
                    }}<span
                        v-if="cancion.parte"
                        class="font-normal text-muted-foreground"
                    >
                        · Parte {{ cancion.parte }}</span
                    >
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
                        {{ cancion.interprete ?? 'Intérprete desconocido' }} —
                        {{ cancion.album.titulo }}
                    </template>
                </p>

                <BarraDeTiempo />
            </div>
        </template>

        <div v-else class="flex flex-1 items-center justify-center gap-2">
            <AppLogoIcon class="size-7 shrink-0" />
            <span
                class="hidden truncate text-sm font-medium tracking-wide text-muted-foreground sm:inline"
            >
                Puya
            </span>
        </div>
    </div>
</template>
