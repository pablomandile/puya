<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Boxes, ListMusic, Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import { SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useScripts } from '@/composables/useScripts';
import { show as verPlaylist } from '@/routes/playlists';
import type { ResumenPlaylist } from '@/types/catalogo';

/**
 * Una playlist en la barra lateral, suelta o adentro de una carpeta.
 *
 * - Se arrastra: sobre un script, para copiarla, o sobre una carpeta, para
 *   meterla adentro.
 * - Recibe canciones o un álbum arrastrados desde la biblioteca (con
 *   confirmación), si quien mira la puede editar.
 */
const props = defineProps<{
    p: ResumenPlaylist;
    /** Muestra quién la armó (en «De otros»). */
    conAutor?: boolean;
    /** Adentro de una carpeta: el candado ya está en la carpeta. */
    enCarpeta?: boolean;
}>();

const page = usePage();
const { isCurrentUrl } = useCurrentUrl();
const { empezarArrastre, terminarArrastre } = useScripts();

/** Se arrastra si hay dónde soltarla: un script o una carpeta que se pueden cambiar. */
const arrastrable = computed(
    () =>
        page.props.scripts.some((s) => s.editable) ||
        (props.p.editable && page.props.carpetas.some((c) => c.editable)),
);

const temas = useArrastrarAPlaylist();
const sobre = ref(false);

const alPasar = (e: DragEvent) => {
    if (!props.p.editable || !temas.traeTemas(e)) {
        return;
    }

    // Sin esto el navegador no deja soltar.
    e.preventDefault();
    e.dataTransfer!.dropEffect = 'copy';
    sobre.value = true;
};

const alSoltar = (e: DragEvent) => {
    if (!props.p.editable || !temas.traeTemas(e)) {
        return;
    }

    e.preventDefault();
    sobre.value = false;
    temas.soltar(e, props.p);
};

const resaltado = computed(() => ({
    'ring-2 ring-primary': sobre.value,
    'outline-1 outline-sidebar-border outline-dashed':
        props.p.editable && temas.arrastrando.value !== null && !sobre.value,
}));
</script>

<template>
    <SidebarMenuItem
        :data-test="`playlist-${p.id}`"
        @dragover="alPasar"
        @dragleave="sobre = false"
        @drop="alSoltar"
    >
        <SidebarMenuButton
            as-child
            :size="enCarpeta ? 'sm' : 'default'"
            :is-active="isCurrentUrl(verPlaylist(p.id))"
            :tooltip="conAutor ? `${p.nombre} · de ${p.autor}` : p.nombre"
            :class="resaltado"
        >
            <Link
                :href="verPlaylist(p.id)"
                :draggable="arrastrable"
                :title="
                    conAutor
                        ? `De ${p.autor}`
                        : arrastrable
                          ? 'Arrastrala sobre un script o una carpeta'
                          : undefined
                "
                @dragstart="arrastrable && empezarArrastre($event, p.id)"
                @dragend="terminarArrastre"
            >
                <Boxes v-if="p.grupo" />
                <ListMusic v-else />
                <span class="truncate">{{ p.nombre }}</span>
                <Lock
                    v-if="p.privada && !enCarpeta"
                    class="size-3! shrink-0 opacity-60"
                    :class="{ 'ml-auto': !conAutor }"
                    :aria-label="
                        conAutor
                            ? 'No está en ningún lugar'
                            : 'Solo vos y el superadmin'
                    "
                    data-test="candado-playlist"
                />
                <span
                    v-if="conAutor"
                    class="ml-auto max-w-[45%] truncate text-xs text-sidebar-foreground/50"
                    >{{ p.autor }}</span
                >
            </Link>
        </SidebarMenuButton>
    </SidebarMenuItem>
</template>
