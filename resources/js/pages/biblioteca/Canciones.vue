<script setup lang="ts">
import { Head, InfiniteScroll, router } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import TablaDeCanciones from '@/components/catalogo/TablaDeCanciones.vue';
import { canciones } from '@/routes';
import type { FilaCancion, OrdenCanciones } from '@/types/catalogo';

const props = defineProps<{
    orden: OrdenCanciones;
    dir: 'asc' | 'desc';
    total: number;
    /** De a tandas: el scroll infinito va pidiendo las que siguen. */
    pistas: { data: FilaCancion[] };
}>();

/** Tocar la columna por la que ya se ordena invierte el sentido. */
const ordenar = (columna: OrdenCanciones) => {
    const dir = props.orden === columna && props.dir === 'asc' ? 'desc' : 'asc';

    router.get(
        canciones.url(),
        { orden: columna, dir },
        {
            preserveState: true,
            /*
             * `reset` vuelve a armar la lista desde la primera tanda, pero
             * convierte la visita en parcial: sin `only`, Inertia sólo pide
             * `pistas` y la página no se entera del orden nuevo.
             */
            only: ['pistas', 'orden', 'dir'],
            reset: ['pistas'],
        },
    );
};
</script>

<template>
    <Head title="Canciones" />

    <div class="space-y-4 py-4 md:py-6">
        <div
            class="flex flex-wrap items-baseline justify-between gap-2 px-4 md:px-6"
        >
            <h1 class="text-xl font-semibold">Canciones</h1>
            <p v-if="total" class="text-sm text-muted-foreground">
                {{ total }} {{ total === 1 ? 'canción' : 'canciones' }}
            </p>
            <p
                v-if="total > 1"
                class="hidden w-full text-xs text-muted-foreground [@media(hover:none)]:block"
            >
                Mantené apretada una canción para elegir varias.
            </p>
        </div>

        <div
            v-if="!total"
            class="mx-4 rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground md:mx-6"
        >
            Todavía no hay canciones en la biblioteca.
        </div>

        <InfiniteScroll
            v-else
            data="pistas"
            items-element="#filas-de-canciones"
            preserve-url
            class="px-1 md:px-3"
        >
            <TablaDeCanciones
                :pistas="pistas.data"
                :orden="orden"
                :dir="dir"
                id-del-cuerpo="filas-de-canciones"
                @ordenar="ordenar"
            />

            <template #loading>
                <p
                    class="flex items-center justify-center gap-2 py-4 text-sm text-muted-foreground"
                >
                    <Loader2 class="size-4 animate-spin" />
                    Cargando más canciones…
                </p>
            </template>
        </InfiniteScroll>
    </div>
</template>
