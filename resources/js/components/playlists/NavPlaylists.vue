<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ListMusic, Lock, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';
import { useScripts } from '@/composables/useScripts';
import { show as verPlaylist } from '@/routes/playlists';
import type { ResumenPlaylist } from '@/types/catalogo';

/**
 * Las playlists en la barra lateral: las mías arriba y, debajo, las de los
 * demás que veo (las de mis lugares), con el nombre de quien la armó. Las
 * que no están en ningún lugar llevan un candado: sólo las ven su dueño y
 * los admins.
 */
const page = usePage();
const { isCurrentUrl } = useCurrentUrl();

const mias = computed(() => page.props.playlists.filter((p) => p.mia));
const deOtros = computed(() => page.props.playlists.filter((p) => !p.mia));

const { abrir: abrirNueva } = useNuevaPlaylist();

/*
 * Una playlist se arrastra y se suelta sobre un script que uno puede cambiar
 * (en la sección Scripts, o en la página de un script abierto) para copiarla ahí.
 */
const { empezarArrastre, terminarArrastre } = useScripts();
const puedeCopiar = computed(() => page.props.scripts.some((s) => s.editable));

/*
 * Y al revés: canciones o un álbum arrastrados desde la biblioteca se sueltan
 * sobre una playlist para agregarlos (con confirmación). Sólo las que quien
 * mira puede editar.
 */
const temas = useArrastrarAPlaylist();
const sobre = ref<number | null>(null);

const alPasar = (e: DragEvent, p: ResumenPlaylist) => {
    if (!p.editable || !temas.traeTemas(e)) {
        return;
    }

    // Sin esto el navegador no deja soltar.
    e.preventDefault();
    e.dataTransfer!.dropEffect = 'copy';
    sobre.value = p.id;
};

const alSoltar = (e: DragEvent, p: ResumenPlaylist) => {
    if (!p.editable || !temas.traeTemas(e)) {
        return;
    }

    e.preventDefault();
    sobre.value = null;
    temas.soltar(e, p);
};

const resaltado = (p: ResumenPlaylist) => ({
    'ring-2 ring-primary': sobre.value === p.id,
    'outline-1 outline-sidebar-border outline-dashed':
        p.editable && temas.arrastrando.value !== null && sobre.value !== p.id,
});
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
            <SidebarMenuItem
                v-for="p in mias"
                :key="p.id"
                :data-test="`playlist-${p.id}`"
                @dragover="alPasar($event, p)"
                @dragleave="sobre === p.id && (sobre = null)"
                @drop="alSoltar($event, p)"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(verPlaylist(p.id))"
                    :tooltip="p.nombre"
                    :class="resaltado(p)"
                >
                    <Link
                        :href="verPlaylist(p.id)"
                        :draggable="puedeCopiar"
                        :title="
                            puedeCopiar
                                ? 'Arrastrala sobre un script para copiarla'
                                : undefined
                        "
                        @dragstart="
                            puedeCopiar && empezarArrastre($event, p.id)
                        "
                        @dragend="terminarArrastre"
                    >
                        <ListMusic />
                        <span class="truncate">{{ p.nombre }}</span>
                        <Lock
                            v-if="p.privada"
                            class="ml-auto size-3! shrink-0 opacity-60"
                            aria-label="Solo vos y los admins"
                            data-test="candado-playlist"
                        />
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
                <SidebarMenuItem
                    v-for="p in deOtros"
                    :key="p.id"
                    :data-test="`playlist-${p.id}`"
                    @dragover="alPasar($event, p)"
                    @dragleave="sobre === p.id && (sobre = null)"
                    @drop="alSoltar($event, p)"
                >
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(verPlaylist(p.id))"
                        :tooltip="`${p.nombre} · de ${p.autor}`"
                        :class="resaltado(p)"
                    >
                        <Link
                            :href="verPlaylist(p.id)"
                            :title="`De ${p.autor}`"
                            :draggable="puedeCopiar"
                            @dragstart="
                                puedeCopiar && empezarArrastre($event, p.id)
                            "
                            @dragend="terminarArrastre"
                        >
                            <ListMusic />
                            <span class="truncate">{{ p.nombre }}</span>
                            <Lock
                                v-if="p.privada"
                                class="size-3! shrink-0 opacity-60"
                                aria-label="No está en ningún lugar"
                            />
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
