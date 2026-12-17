<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AudioLines,
    ChevronDown,
    ChevronUp,
    Cloud,
    Loader2,
    Play,
} from '@lucide/vue';
import AgregarAPlaylist from '@/components/playlists/AgregarAPlaylist.vue';
import { useReproductor } from '@/composables/useReproductor';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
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
 *
 * Doble clic en una fila (o tocarla, en el celular) reproduce desde ahí: la
 * cola son las filas de la tabla.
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

const {
    cancion: actual,
    sonando,
    reproducir,
    alternar,
    tocarFila,
    enLaNube,
} = useReproductor();
const { estados } = useTraerDeLaNube();

const esLaActual = (p: FilaCancion) => actual.value?.id === p.id;

const reproducirDesde = (i: number) => {
    if (esLaActual(props.pistas[i])) {
        alternar();

        return;
    }

    reproducir(props.pistas, i);
};
</script>

<template>
    <table class="w-full table-fixed text-sm" data-test="canciones">
        <thead>
            <tr>
                <th
                    scope="col"
                    class="sticky top-16 z-10 w-9 border-b bg-background/95 backdrop-blur"
                >
                    <span class="sr-only">Reproducir</span>
                </th>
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
                <th
                    scope="col"
                    class="sticky top-16 z-10 w-10 border-b bg-background/95 backdrop-blur"
                >
                    <span class="sr-only">Agregar a playlist</span>
                </th>
            </tr>
        </thead>
        <tbody :id="idDelCuerpo">
            <tr
                v-for="(p, i) in pistas"
                :key="p.id"
                class="group border-b border-border/50 select-none odd:bg-muted/30 hover:bg-muted/60"
                :class="{ 'bg-muted! font-medium': esLaActual(p) }"
                :aria-current="esLaActual(p) ? 'true' : undefined"
                :data-test="`cancion-${p.id}`"
                @click="tocarFila($event, () => reproducirDesde(i))"
                @dblclick="tocarFila($event, () => reproducirDesde(i))"
            >
                <td class="py-1 pl-1.5 text-center">
                    <button
                        type="button"
                        class="inline-flex size-6 items-center justify-center rounded hover:bg-foreground/10"
                        :class="
                            esLaActual(p)
                                ? ''
                                : 'opacity-0 group-hover:opacity-100 focus-visible:opacity-100'
                        "
                        :aria-label="
                            esLaActual(p) && sonando
                                ? `Pausar ${p.titulo}`
                                : `Reproducir ${p.titulo}`
                        "
                        @click="reproducirDesde(i)"
                    >
                        <AudioLines
                            v-if="esLaActual(p) && sonando"
                            class="size-4 group-hover:hidden"
                        />
                        <Play
                            class="size-3.5 fill-current"
                            :class="{
                                'hidden group-hover:block':
                                    esLaActual(p) && sonando,
                            }"
                        />
                    </button>
                </td>
                <td class="px-3 py-1.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="truncate" :title="p.titulo">{{
                            p.titulo
                        }}</span>
                        <Loader2
                            v-if="estados[p.id] === 'trayendo'"
                            class="size-3.5 shrink-0 animate-spin text-muted-foreground"
                            aria-label="Trayendo de la nube"
                        />
                        <Cloud
                            v-else-if="enLaNube(p)"
                            class="size-3.5 shrink-0 text-muted-foreground/60"
                            aria-label="Está en la nube: se trae al escucharla"
                        />
                    </div>
                    <!-- En el celular el intérprete va abajo del título. -->
                    <p class="truncate text-xs opacity-70 md:hidden">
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
                <td
                    class="py-0.5 text-center opacity-0 group-hover:opacity-100 focus-within:opacity-100 has-data-[state=open]:opacity-100 [@media(hover:none)]:opacity-100"
                >
                    <AgregarAPlaylist :pistas="[p.id]" :que="p.titulo" />
                </td>
            </tr>
        </tbody>
    </table>
</template>
