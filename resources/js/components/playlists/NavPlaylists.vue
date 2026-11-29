<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ListMusic, Plus } from '@lucide/vue';
import { computed } from 'vue';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';
import { show as verPlaylist } from '@/routes/playlists';

/**
 * Las playlists en la barra lateral: las mías arriba y, debajo, las de los
 * demás con el nombre de quien la armó. Todas se pueden escuchar.
 */
const page = usePage();
const { isCurrentUrl } = useCurrentUrl();

const mias = computed(() => page.props.playlists.filter((p) => p.mia));
const deOtros = computed(() => page.props.playlists.filter((p) => !p.mia));

const { abrir: abrirNueva } = useNuevaPlaylist();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>Playlists</SidebarGroupLabel>
        <SidebarGroupAction
            title="Nueva playlist"
            data-test="nueva-playlist"
            @click="abrirNueva()"
        >
            <Plus />
            <span class="sr-only">Nueva playlist</span>
        </SidebarGroupAction>

        <SidebarMenu>
            <SidebarMenuItem v-for="p in mias" :key="p.id">
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(verPlaylist(p.id))"
                    :tooltip="p.nombre"
                >
                    <Link :href="verPlaylist(p.id)">
                        <ListMusic />
                        <span>{{ p.nombre }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>

            <li
                v-if="!mias.length"
                class="px-2 py-1 text-xs text-sidebar-foreground/60 group-data-[collapsible=icon]:hidden"
            >
                Todavía no armaste ninguna.
            </li>
        </SidebarMenu>

        <template v-if="deOtros.length">
            <SidebarGroupLabel class="mt-2 h-6 text-[11px]"
                >De otros</SidebarGroupLabel
            >
            <SidebarMenu>
                <SidebarMenuItem v-for="p in deOtros" :key="p.id">
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(verPlaylist(p.id))"
                        :tooltip="`${p.nombre} · de ${p.autor}`"
                    >
                        <Link
                            :href="verPlaylist(p.id)"
                            :title="`De ${p.autor}`"
                        >
                            <ListMusic />
                            <span class="truncate">{{ p.nombre }}</span>
                            <span
                                class="ml-auto max-w-[45%] truncate text-xs text-sidebar-foreground/50"
                                >{{ p.autor }}</span
                            >
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </template>
    </SidebarGroup>
</template>
