<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, Cloud } from '@lucide/vue';
import { duracion } from '@/lib/formato';
import { interpretes } from '@/routes';
import { show as verAlbum } from '@/routes/albums';
import type { FilaCancion, OrdenCanciones } from '@/types/catalogo';

/**
 * La tabla de canciones de un reproductor de escritorio. Si recibe `orden`, los
 * encabezados ordenan; si no, es una lista fija (el buscador).
 *
 * No va dentro de un contenedor con overflow: rompería el encabezado fijo.
 * Para que no desborde en pantallas chicas, las columnas se van escondiendo.
 */
const props = defineProps<{
    pistas: FilaCancion[];
    orden?: OrdenCanciones;
    dir?: 'asc' | 'desc';
    /** Para que el scroll infinito encuentre dónde agregar filas. */
    idDelCuerpo?: string;
}>();

const emit = defineEmits<{ ordenar: [columna: OrdenCanciones] }>();

const columnas: {
    clave: OrdenCanciones;
    titulo: string;
    clase: string;
}[] = [
    { clave: 'titulo', titulo: 'Título', clase: '' },
    {
        clave: 'interprete',
        titulo: 'Intérprete',
        clase: 'hidden md:table-cell w-[22%]',
    },
    { clave: 'album', titulo: 'Álbum', clase: 'hidden lg:table-cell w-[22%]' },
    { clave: 'anio', titulo: 'Año', clase: 'hidden xl:table-cell w-16' },
    { clave: 'genero', titulo: 'Género', clase: 'hidden xl:table-cell w-32' },
    {
        clave: 'duracion',
        titulo: 'Duración',
        clase: 'w-20 text-right',
    },
];

const sentido = (clave: OrdenCanciones) =>
    props.orden === clave
        ? props.dir === 'desc'
            ? 'descending'
            : 'ascending'
        : undefined;

const verInterprete = (nombre: string) => interpretes({ query: { nombre } });
</script>

<template>
    <table class="w-full table-fixed text-sm" data-test="canciones">
        <thead>
            <tr>
                <th
                    v-for="c in columnas"
                    :key="c.clave"
                    scope="col"
                    :aria-sort="sentido(c.clave)"
                    class="sticky top-16 z-10 border-b bg-background/95 px-3 py-2 text-left text-xs font-medium text-muted-foreground backdrop-blur"
                    :class="c.clase"
                >
                    <button
                        v-if="orden"
                        type="button"
                        class="inline-flex items-center gap-1 hover:text-foreground"
                        :class="{ 'text-foreground': orden === c.clave }"
                        @click="emit('ordenar', c.clave)"
                    >
                        {{ c.titulo }}
                        <template v-if="orden === c.clave">
                            <ChevronDown
                                v-if="dir === 'desc'"
                                class="size-3.5"
                            />
                            <ChevronUp v-else class="size-3.5" />
                        </template>
                    </button>
                    <template v-else>{{ c.titulo }}</template>
                </th>
            </tr>
        </thead>
        <tbody :id="idDelCuerpo">
            <tr
                v-for="p in pistas"
                :key="p.id"
                class="border-b border-border/50 odd:bg-muted/30 hover:bg-muted/60"
                :data-test="`cancion-${p.id}`"
            >
                <td class="px-3 py-1.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="truncate" :title="p.titulo">{{
                            p.titulo
                        }}</span>
                        <Cloud
                            v-if="p.enLaNube"
                            class="size-3.5 shrink-0 text-muted-foreground/60"
                            aria-label="Está en la nube: se trae al escucharla"
                        />
                    </div>
                    <!-- En el celular el intérprete va abajo del título. -->
                    <p class="truncate text-xs text-muted-foreground md:hidden">
                        {{ p.interprete ?? '' }}
                    </p>
                </td>
                <td class="hidden truncate px-3 py-1.5 md:table-cell">
                    <Link
                        v-if="p.interprete"
                        :href="verInterprete(p.interprete)"
                        class="hover:underline"
                        :title="p.interprete"
                    >
                        {{ p.interprete }}
                    </Link>
                </td>
                <td class="hidden truncate px-3 py-1.5 lg:table-cell">
                    <Link
                        :href="verAlbum(p.album.id)"
                        class="hover:underline"
                        :title="p.album.titulo"
                    >
                        {{ p.album.titulo }}
                    </Link>
                </td>
                <td
                    class="hidden px-3 py-1.5 text-muted-foreground tabular-nums xl:table-cell"
                >
                    {{ p.anio ?? '' }}
                </td>
                <td
                    class="hidden truncate px-3 py-1.5 text-muted-foreground xl:table-cell"
                >
                    {{ p.genero ?? '' }}
                </td>
                <td
                    class="px-3 py-1.5 text-right text-muted-foreground tabular-nums"
                >
                    {{ duracion(p.duracion) }}
                </td>
            </tr>
        </tbody>
    </table>
</template>
