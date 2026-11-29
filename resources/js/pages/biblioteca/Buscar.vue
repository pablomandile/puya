<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Buscador from '@/components/Buscador.vue';
import GrillaDeAlbumes from '@/components/catalogo/GrillaDeAlbumes.vue';
import TablaDeCanciones from '@/components/catalogo/TablaDeCanciones.vue';
import { interpretes as rutaInterpretes } from '@/routes';
import type {
    FilaCancion,
    ResumenInterprete,
    TarjetaAlbum,
} from '@/types/catalogo';

const props = defineProps<{
    q: string;
    albums: TarjetaAlbum[];
    interpretes: ResumenInterprete[];
    pistas: FilaCancion[];
    totalPistas: number;
}>();

const nada = () =>
    !props.albums.length && !props.interpretes.length && !props.pistas.length;
</script>

<template>
    <Head :title="q ? `Buscar «${q}»` : 'Buscar'" />

    <div class="space-y-8 py-4 md:py-6">
        <div class="space-y-3 px-4 md:px-6">
            <!-- En el celular la caja de la barra no entra: va acá. -->
            <Buscador class="sm:hidden" />
            <h1 class="text-xl font-semibold">
                <template v-if="q.length >= 2"
                    >Resultados para «{{ q }}»</template
                >
                <template v-else>Buscar</template>
            </h1>
        </div>

        <p
            v-if="q.length < 2"
            class="px-4 text-sm text-muted-foreground md:px-6"
        >
            Escribí al menos dos letras del álbum, el intérprete o la canción.
        </p>

        <p
            v-else-if="nada()"
            class="px-4 text-sm text-muted-foreground md:px-6"
        >
            No encontramos nada con «{{ q }}».
        </p>

        <template v-else>
            <section
                v-if="interpretes.length"
                class="space-y-3 px-4 md:px-6"
                aria-labelledby="r-interpretes"
            >
                <h2
                    id="r-interpretes"
                    class="text-sm font-semibold text-muted-foreground"
                >
                    Intérpretes
                </h2>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="i in interpretes" :key="i.nombre">
                        <Link
                            :href="
                                rutaInterpretes({ query: { nombre: i.nombre } })
                            "
                            class="inline-flex max-w-full items-baseline gap-2 rounded-full border px-3 py-1 text-sm hover:bg-muted/60"
                        >
                            <span class="truncate">{{ i.nombre }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                i.canciones
                            }}</span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section
                v-if="albums.length"
                class="space-y-3 px-4 md:px-6"
                aria-labelledby="r-albumes"
            >
                <h2
                    id="r-albumes"
                    class="text-sm font-semibold text-muted-foreground"
                >
                    Álbumes
                </h2>
                <GrillaDeAlbumes :albums="albums" />
            </section>

            <section
                v-if="pistas.length"
                class="space-y-3"
                aria-labelledby="r-canciones"
            >
                <h2
                    id="r-canciones"
                    class="px-4 text-sm font-semibold text-muted-foreground md:px-6"
                >
                    Canciones
                    <span
                        v-if="totalPistas > pistas.length"
                        class="font-normal"
                    >
                        · las primeras {{ pistas.length }} de {{ totalPistas }}:
                        probá con más palabras
                    </span>
                </h2>
                <div class="px-1 md:px-3">
                    <TablaDeCanciones :pistas="pistas" />
                </div>
            </section>
        </template>
    </div>
</template>
