<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { FileText, Lock, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useScripts } from '@/composables/useScripts';
import { show as verScript } from '@/routes/scripts';

/**
 * Los scripts en la barra lateral, debajo de las playlists: los míos y los de
 * mis lugares. Cualquiera crea uno con el + y le suelta playlists encima (las
 * arrastra desde la sección de Playlists) si lo puede cambiar.
 */
const page = usePage();
const { isCurrentUrl } = useCurrentUrl();
const { nuevoAbierto, arrastrando, traePlaylist, soltar } = useScripts();

const scripts = computed(() => page.props.scripts);

/** El script sobre el que está la playlist que se arrastra. */
const sobre = ref<number | null>(null);

const editable = (id: number) =>
    scripts.value.some((s) => s.id === id && s.editable);

const alPasar = (e: DragEvent, id: number) => {
    if (!editable(id) || !traePlaylist(e)) {
        return;
    }

    // Sin esto el navegador no deja soltar.
    e.preventDefault();
    e.dataTransfer!.dropEffect = 'copy';
    sobre.value = id;
};

const alSoltar = (e: DragEvent, id: number) => {
    if (!editable(id) || !traePlaylist(e)) {
        return;
    }

    e.preventDefault();
    sobre.value = null;
    soltar(e, id);
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>Scripts</SidebarGroupLabel>
        <SidebarGroupAction
            title="Nuevo script"
            data-test="nuevo-script"
            @click="nuevoAbierto = true"
        >
            <Plus />
            <span class="sr-only">Nuevo script</span>
        </SidebarGroupAction>

        <SidebarMenu>
            <SidebarMenuItem
                v-for="s in scripts"
                :key="s.id"
                :data-test="`script-${s.id}`"
                @dragover="alPasar($event, s.id)"
                @dragleave="sobre === s.id && (sobre = null)"
                @drop="alSoltar($event, s.id)"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(verScript(s.id))"
                    :tooltip="s.nombre"
                    :class="{
                        'ring-2 ring-primary': sobre === s.id,
                        'outline-1 outline-sidebar-border outline-dashed':
                            s.editable &&
                            arrastrando !== null &&
                            sobre !== s.id,
                    }"
                >
                    <Link :href="verScript(s.id)" draggable="false">
                        <FileText />
                        <span class="truncate">{{ s.nombre }}</span>
                        <Lock
                            v-if="s.privado"
                            class="ml-auto size-3! shrink-0 opacity-60"
                            aria-label="Solo su dueño y el superadmin"
                        />
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>

            <li
                v-if="!scripts.length"
                class="px-2 py-1 text-xs text-sidebar-foreground/60 group-data-[collapsible=icon]:hidden"
            >
                Todavía no hay scripts.
            </li>
        </SidebarMenu>
    </SidebarGroup>
</template>
