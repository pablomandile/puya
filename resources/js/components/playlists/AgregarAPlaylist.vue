<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ListMusic, ListPlus, Plus } from '@lucide/vue';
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
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';

/**
 * «Agregar a playlist»: un tema o un álbum entero, a una de las playlists que
 * quien mira puede editar (las suyas; un admin, todas), o a una nueva.
 */
const props = withDefaults(
    defineProps<{
        pistas: number[];
        /** Para el lector de pantalla y el tooltip: qué se agrega. */
        que: string;
        conTexto?: boolean;
    }>(),
    { conTexto: false },
);

const page = usePage();
const editables = computed(() =>
    page.props.playlists.filter((p) => p.editable),
);

const { abrir: abrirNueva } = useNuevaPlaylist();

const agregar = (id: number) => {
    router.post(
        PlaylistController.agregar.url(id),
        { pistas: props.pistas },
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
                @select="agregar(p.id)"
            >
                <ListMusic class="size-4" />
                <span class="truncate">{{ p.nombre }}</span>
                <span
                    v-if="!p.mia"
                    class="ml-auto truncate text-xs text-muted-foreground"
                    >{{ p.autor }}</span
                >
            </DropdownMenuItem>
            <DropdownMenuSeparator v-if="editables.length" />
            <DropdownMenuItem @select="abrirNueva(pistas)">
                <Plus class="size-4" />
                Nueva playlist…
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
