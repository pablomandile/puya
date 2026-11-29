<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppSidebar from '@/components/AppSidebar.vue';
import BarraSuperior from '@/components/BarraSuperior.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NuevaPlaylist from '@/components/playlists/NuevaPlaylist.vue';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

/**
 * El layout de la app, como un reproductor de escritorio: la barra lateral con
 * la biblioteca a la izquierda y, a la derecha, la barra de reproducción
 * arriba y el contenido abajo.
 *
 * Es el layout por defecto de todas las páginas (app.ts), así que Inertia lo
 * mantiene montado al navegar: la barra de arriba no se corta, y en el paso
 * siguiente la música tampoco.
 */
withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const sidebarAbierta = usePage().props.sidebarOpen;
</script>

<template>
    <SidebarProvider :default-open="sidebarAbierta">
        <AppSidebar />
        <SidebarInset class="min-w-0 overflow-x-clip">
            <BarraSuperior />
            <!-- Las migas sólo cuando hay adónde volver (una carpeta de la nube, un álbum). -->
            <nav
                v-if="breadcrumbs.length > 1"
                class="border-b px-4 py-2 md:px-6"
                aria-label="Ubicación"
            >
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </nav>
            <slot />
        </SidebarInset>
        <NuevaPlaylist />
        <Toaster />
    </SidebarProvider>
</template>
