<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronRight, Folder, FolderOpen, Lock } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CarpetaController from '@/actions/App/Http/Controllers/CarpetaController';
import FilaPlaylist from '@/components/playlists/FilaPlaylist.vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useScripts } from '@/composables/useScripts';
import { show as verCarpeta } from '@/routes/carpetas';
import { show as verPlaylist } from '@/routes/playlists';
import type { ResumenCarpeta, ResumenPlaylist } from '@/types/catalogo';

/**
 * Una carpeta en la barra lateral: se abre y se cierra (y se acuerda, en este
 * navegador), y debajo van sus playlists. Soltar una playlist encima la mete
 * adentro, si quien mira puede editar las dos.
 */
const props = defineProps<{
    c: ResumenCarpeta;
    playlists: ResumenPlaylist[];
    conAutor?: boolean;
}>();

const CLAVE = 'puya.carpetas-abiertas';

const leerAbiertas = (): number[] => {
    try {
        const guardado: unknown = JSON.parse(
            localStorage.getItem(CLAVE) ?? '[]',
        );

        return Array.isArray(guardado) ? guardado.map(Number) : [];
    } catch {
        return [];
    }
};

const { currentUrl, isCurrentUrl } = useCurrentUrl();

/** Si estoy en la carpeta o en una de sus playlists. */
const estoyAdentro = () =>
    isCurrentUrl(verCarpeta(props.c.id)) ||
    props.playlists.some((p) => isCurrentUrl(verPlaylist(p.id)));

/** Abierta si quedó abierta, o si estoy adentro. */
const abierta = ref(leerAbiertas().includes(props.c.id) || estoyAdentro());

// La barra no se vuelve a montar al navegar: al entrar, se abre.
watch(currentUrl, () => {
    if (estoyAdentro()) {
        abierta.value = true;
    }
});

watch(abierta, (si) => {
    const otras = leerAbiertas().filter((id) => id !== props.c.id);
    localStorage.setItem(
        CLAVE,
        JSON.stringify(si ? [...otras, props.c.id] : otras),
    );
});

const scripts = useScripts();
const sobre = ref(false);

/** Una playlist que se puede mover y que no está ya acá. */
const aceptaLaQueViene = computed(
    () =>
        props.c.editable &&
        scripts.arrastrando.value !== null &&
        !props.playlists.some((p) => p.id === scripts.arrastrando.value),
);

const alPasar = (e: DragEvent) => {
    if (!aceptaLaQueViene.value || !scripts.traePlaylist(e)) {
        return;
    }

    e.preventDefault();
    e.dataTransfer!.dropEffect = 'copy';
    sobre.value = true;
};

const alSoltar = (e: DragEvent) => {
    if (!aceptaLaQueViene.value || !scripts.traePlaylist(e)) {
        return;
    }

    e.preventDefault();
    sobre.value = false;

    const id = Number(e.dataTransfer?.getData('application/x-puya-playlist'));
    scripts.terminarArrastre();

    if (id > 0) {
        router.post(
            CarpetaController.ponerPlaylist.url(props.c.id),
            { playlist_id: id },
            {
                preserveScroll: true,
                preserveState: true,
                only: [
                    'playlists',
                    'carpetas',
                    'playlist',
                    'lugares',
                    'adentro',
                    'paraAgregar',
                ],
                onSuccess: () => (abierta.value = true),
            },
        );
    }
};
</script>

<template>
    <Collapsible v-model:open="abierta" as-child>
        <SidebarMenuItem
            :data-test="`carpeta-${c.id}`"
            @dragover="alPasar"
            @dragleave="sobre = false"
            @drop="alSoltar"
        >
            <SidebarMenuButton
                as-child
                :is-active="isCurrentUrl(verCarpeta(c.id))"
                :tooltip="conAutor ? `${c.nombre} · de ${c.autor}` : c.nombre"
                :class="{
                    'ring-2 ring-primary': sobre,
                    'outline-1 outline-sidebar-border outline-dashed':
                        aceptaLaQueViene && !sobre,
                }"
            >
                <Link
                    :href="verCarpeta(c.id)"
                    :title="conAutor ? `De ${c.autor}` : undefined"
                    class="pr-8"
                >
                    <FolderOpen v-if="abierta" />
                    <Folder v-else />
                    <span class="truncate">{{ c.nombre }}</span>
                    <Lock
                        v-if="c.privada"
                        class="size-3! shrink-0 opacity-60"
                        :class="{ 'ml-auto': !conAutor }"
                        aria-label="Solo su dueño y el superadmin"
                        data-test="candado-carpeta"
                    />
                    <span
                        v-if="conAutor"
                        class="ml-auto max-w-[40%] truncate text-xs text-sidebar-foreground/50"
                        >{{ c.autor }}</span
                    >
                </Link>
            </SidebarMenuButton>

            <CollapsibleTrigger as-child>
                <SidebarMenuAction
                    class="transition-transform data-[state=open]:rotate-90"
                    :data-test="`abrir-carpeta-${c.id}`"
                >
                    <ChevronRight />
                    <span class="sr-only">{{
                        abierta ? 'Cerrar la carpeta' : 'Abrir la carpeta'
                    }}</span>
                </SidebarMenuAction>
            </CollapsibleTrigger>

            <CollapsibleContent>
                <SidebarMenuSub class="mr-0 pr-0">
                    <FilaPlaylist
                        v-for="p in playlists"
                        :key="p.id"
                        :p="p"
                        en-carpeta
                    />
                    <li
                        v-if="!playlists.length"
                        class="px-2 py-1 text-xs text-sidebar-foreground/60"
                    >
                        Todavía no tiene playlists.
                    </li>
                </SidebarMenuSub>
            </CollapsibleContent>
        </SidebarMenuItem>
    </Collapsible>
</template>
