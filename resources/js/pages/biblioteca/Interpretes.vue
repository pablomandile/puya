<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import GrillaDeAlbumes from '@/components/catalogo/GrillaDeAlbumes.vue';
import { interpretes as rutaInterpretes } from '@/routes';
import type { ResumenInterprete, TarjetaAlbum } from '@/types/catalogo';

const props = defineProps<{
    interpretes: ResumenInterprete[];
    elegido: {
        nombre: string;
        albums: TarjetaAlbum[];
        apareceEn: TarjetaAlbum[];
    } | null;
}>();

const page = usePage();

/*
 * En la compu se ven las dos columnas: la lista y el elegido (el primero, si
 * no se eligió ninguno). En el celular no entran: sin elegir se ve la lista, y
 * al elegir, el intérprete con un «volver».
 */
const eligioAlguno = computed(
    () =>
        new URL(page.url, 'http://puya.local').searchParams.get('nombre') !==
        null,
);

const resumenDe = computed(() =>
    props.interpretes.find(
        (i) =>
            i.nombre.toLocaleLowerCase() ===
            props.elegido?.nombre.toLocaleLowerCase(),
    ),
);

const ver = (nombre: string) => rutaInterpretes({ query: { nombre } });

const plural = (n: number, uno: string, varios: string) =>
    `${n} ${n === 1 ? uno : varios}`;
</script>

<template>
    <Head :title="elegido && eligioAlguno ? elegido.nombre : 'Intérpretes'" />

    <div
        v-if="!interpretes.length"
        class="m-4 rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground md:m-6"
    >
        Todavía no hay intérpretes en la biblioteca.
    </div>

    <div v-else class="flex min-w-0">
        <!-- La lista: una columna fija con su propio scroll. -->
        <nav
            aria-label="Intérpretes"
            class="w-full shrink-0 border-r md:sticky md:top-16 md:block md:h-[calc(100svh-4rem)] md:w-64 md:overflow-y-auto"
            :class="{ 'hidden md:block': eligioAlguno }"
        >
            <ul class="py-2">
                <li v-for="i in interpretes" :key="i.nombre">
                    <Link
                        :href="ver(i.nombre)"
                        preserve-state
                        preserve-scroll
                        class="flex items-baseline justify-between gap-2 px-4 py-1.5 text-sm hover:bg-muted/60"
                        :class="
                            elegido?.nombre === i.nombre
                                ? 'bg-muted font-medium'
                                : ''
                        "
                        :aria-current="
                            elegido?.nombre === i.nombre ? 'page' : undefined
                        "
                    >
                        <span class="truncate">{{ i.nombre }}</span>
                        <span
                            class="shrink-0 text-xs text-muted-foreground tabular-nums"
                            >{{ i.canciones }}</span
                        >
                    </Link>
                </li>
            </ul>
        </nav>

        <section
            v-if="elegido"
            class="min-w-0 flex-1 space-y-8 p-4 md:p-6"
            :class="{ 'hidden md:block': !eligioAlguno }"
        >
            <div class="space-y-1">
                <Link
                    :href="rutaInterpretes()"
                    class="-ml-1 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground md:hidden"
                >
                    <ChevronLeft class="size-4" />
                    Intérpretes
                </Link>
                <h1 class="text-2xl font-bold wrap-break-word">
                    {{ elegido.nombre }}
                </h1>
                <p v-if="resumenDe" class="text-sm text-muted-foreground">
                    {{ plural(resumenDe.albumes, 'álbum', 'álbumes') }} ·
                    {{ plural(resumenDe.canciones, 'canción', 'canciones') }}
                </p>
            </div>

            <div v-if="elegido.albums.length" class="space-y-3">
                <h2 class="text-sm font-semibold text-muted-foreground">
                    Álbumes
                </h2>
                <GrillaDeAlbumes :albums="elegido.albums" mostrar-anio />
            </div>

            <div v-if="elegido.apareceEn.length" class="space-y-3">
                <h2 class="text-sm font-semibold text-muted-foreground">
                    También aparece en
                </h2>
                <GrillaDeAlbumes :albums="elegido.apareceEn" />
            </div>
        </section>
    </div>
</template>
