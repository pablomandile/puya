<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Boxes, ListMusic, ListPlus, Plus } from '@lucide/vue';
import { computed } from 'vue';
import PlaylistController from '@/actions/App/Http/Controllers/PlaylistController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';

/**
 * «Agregar a playlist»: un tema o un álbum entero, a una de las playlists que
 * quien mira puede editar (las suyas; un admin, todas), o a una nueva.
 *
 * Con `titulos` (la barra de selección del celular), antes de agregar pregunta
 * con el mismo modal que al arrastrar; `alTerminar` avisa cuando se agregaron.
 *
 * Con `items` (filas elegidas de una playlist) se copian esas filas tal cual,
 * con sus pausas y partes, en vez de `pistas`.
 */
const props = withDefaults(
    defineProps<{
        pistas: number[];
        /** Para el lector de pantalla y el tooltip: qué se agrega. */
        que: string;
        conTexto?: boolean;
        titulos?: string[];
        items?: number[];
        /** Cuántos de los `items` son pausas. */
        pausas?: number;
        alTerminar?: () => void;
    }>(),
    {
        conTexto: false,
        titulos: undefined,
        items: undefined,
        pausas: 0,
        alTerminar: undefined,
    },
);

const page = usePage();
const editables = computed(() =>
    page.props.playlists.filter((p) => p.editable),
);

const { abrir: abrirNueva } = useNuevaPlaylist();
const { pedirConfirmacion } = useArrastrarAPlaylist();

/** Una playlist nueva, o un grupo nuevo (para insertar después en otras), con esto. */
const nueva = (grupo = false) => {
    abrirNueva(props.pistas, props.items ?? [], props.pausas, grupo);
    props.alTerminar?.();
};

const agregar = (p: { id: number; nombre: string }) => {
    if (props.titulos) {
        pedirConfirmacion(
            { id: p.id, nombre: p.nombre },
            props.items
                ? {
                      items: props.items,
                      titulos: props.titulos,
                      pausas: props.pausas,
                  }
                : { pistas: props.pistas, titulos: props.titulos },
            props.alTerminar,
        );

        return;
    }

    router.post(
        PlaylistController.agregar.url(p.id),
        props.items ? { items: props.items } : { pistas: props.pistas },
        /*
         * Sólo se refresca la lista de playlists (y llega el aviso): recargar
         * la página entera devolvería Canciones a la primera tanda.
         */
        { preserveScroll: true, preserveState: true, only: ['playlists'] },
    );
};
</script>

<template>
    <DropdownMenu :modal="false">
        <DropdownMenuTrigger as-child>
            <Button
                v-if="conTexto"
                size="sm"
                variant="outline"
                data-test="agregar-a-playlist"
            >
                <ListPlus class="size-4" />
                Agregar a playlist
            </Button>
            <Button
                v-else
                size="icon"
                variant="ghost"
                class="size-8 text-muted-foreground"
                :aria-label="`Agregar ${que} a una playlist`"
                :title="`Agregar ${que} a una playlist`"
            >
                <ListPlus class="size-4" />
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-60">
            <DropdownMenuLabel class="text-xs text-muted-foreground">
                Agregar a…
            </DropdownMenuLabel>
            <DropdownMenuItem
                v-for="p in editables"
                :key="p.id"
                @select="agregar(p)"
            >
                <Boxes v-if="p.grupo" class="size-4" />
                <ListMusic v-else class="size-4" />
                <span class="truncate">{{ p.nombre }}</span>
                <span
                    v-if="!p.mia"
                    class="ml-auto truncate text-xs text-muted-foreground"
                    >{{ p.autor }}</span
                >
            </DropdownMenuItem>
            <DropdownMenuSeparator v-if="editables.length" />
            <DropdownMenuItem @select="nueva()">
                <Plus class="size-4" />
                Nueva playlist…
            </DropdownMenuItem>
            <DropdownMenuItem data-test="nuevo-grupo-con" @select="nueva(true)">
                <Boxes class="size-4" />
                Nuevo grupo…
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
