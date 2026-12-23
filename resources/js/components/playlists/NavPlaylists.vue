<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Boxes, FolderPlus, ListMusic, Plus } from '@lucide/vue';
import { computed } from 'vue';
import CarpetaEnBarra from '@/components/playlists/CarpetaEnBarra.vue';
import FilaPlaylist from '@/components/playlists/FilaPlaylist.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
} from '@/components/ui/sidebar';
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';

/**
 * Las playlists en la barra lateral: las mías arriba y, debajo, las de los
 * demás que veo (las de mis lugares), con el nombre de quien la armó.
 *
 * Primero van las carpetas («Retiro de enero»), que se abren y muestran sus
 * playlists; después, las playlists sueltas. Lo que no está en ningún lugar
 * lleva un candado: sólo lo ven su dueño y el superadmin.
 */
const page = usePage();

const sueltas = computed(() =>
    page.props.playlists.filter((p) => p.carpeta === null && !p.grupo),
);

/** Los grupos sueltos van aparte, debajo: primero los míos. */
const grupos = computed(() =>
    page.props.playlists.filter((p) => p.carpeta === null && p.grupo),
);
const mias = computed(() => sueltas.value.filter((p) => p.mia));
const deOtros = computed(() => sueltas.value.filter((p) => !p.mia));

const carpetasMias = computed(() => page.props.carpetas.filter((c) => c.mia));
const carpetasDeOtros = computed(() =>
    page.props.carpetas.filter((c) => !c.mia),
);

const adentroDe = (id: number) =>
    page.props.playlists.filter((p) => p.carpeta === id);

const { abrir: abrirNueva, abrirCarpeta } = useNuevaPlaylist();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>Playlists</SidebarGroupLabel>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <SidebarGroupAction
                    title="Nueva playlist o carpeta"
                    data-test="nueva-playlist"
                >
                    <Plus />
                    <span class="sr-only">Nueva playlist o carpeta</span>
                </SidebarGroupAction>
            </DropdownMenuTrigger>
            <!-- Sin devolverle el foco al +: se lo quitaría al nombre del diálogo. -->
            <DropdownMenuContent
                side="right"
                align="start"
                @close-auto-focus.prevent
            >
                <DropdownMenuItem
                    data-test="nueva-playlist-opcion"
                    @select="abrirNueva()"
                >
                    <ListMusic />
                    Nueva playlist
                </DropdownMenuItem>
                <DropdownMenuItem
                    data-test="nuevo-grupo"
                    @select="abrirNueva([], [], 0, true)"
                >
                    <Boxes />
                    Nuevo grupo
                </DropdownMenuItem>
                <DropdownMenuItem
                    data-test="nueva-carpeta"
                    @select="abrirCarpeta()"
                >
                    <FolderPlus />
                    Nueva carpeta
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <SidebarMenu>
            <CarpetaEnBarra
                v-for="c in carpetasMias"
                :key="`c${c.id}`"
                :c="c"
                :playlists="adentroDe(c.id)"
            />
            <FilaPlaylist v-for="p in mias" :key="p.id" :p="p" />

            <li
                v-if="!mias.length && !carpetasMias.length"
                class="px-2 py-1 text-xs text-sidebar-foreground/60 group-data-[collapsible=icon]:hidden"
            >
                Todavía no armaste ninguna.
            </li>
        </SidebarMenu>

        <template v-if="deOtros.length || carpetasDeOtros.length">
            <SidebarGroupLabel class="mt-2 h-6 text-[11px]"
                >De otros</SidebarGroupLabel
            >
            <SidebarMenu>
                <CarpetaEnBarra
                    v-for="c in carpetasDeOtros"
                    :key="`c${c.id}`"
                    :c="c"
                    :playlists="adentroDe(c.id)"
                    con-autor
                />
                <FilaPlaylist
                    v-for="p in deOtros"
                    :key="p.id"
                    :p="p"
                    con-autor
                />
            </SidebarMenu>
        </template>

        <!-- Grupos: se insertan (copiados) en otras playlists. -->
        <template v-if="grupos.length">
            <SidebarGroupLabel class="mt-2 h-6 text-[11px]"
                >Grupos</SidebarGroupLabel
            >
            <SidebarMenu data-test="grupos-barra">
                <FilaPlaylist
                    v-for="p in grupos"
                    :key="p.id"
                    :p="p"
                    :con-autor="!p.mia"
                />
            </SidebarMenu>
        </template>
    </SidebarGroup>
</template>
