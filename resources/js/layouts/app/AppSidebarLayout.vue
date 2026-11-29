<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { WifiOff } from '@lucide/vue';
import { useOnline } from '@vueuse/core';
import AppSidebar from '@/components/AppSidebar.vue';
import BarraSuperior from '@/components/BarraSuperior.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NuevaPlaylist from '@/components/playlists/NuevaPlaylist.vue';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { dispositivo } from '@/routes';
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

const page = usePage();
const sidebarAbierta = page.props.sidebarOpen;
const enLinea = useOnline();
</script>

<template>
    <SidebarProvider :default-open="sidebarAbierta">
        <AppSidebar />
        <SidebarInset class="min-w-0 overflow-x-clip">
            <BarraSuperior />
            <div
                v-if="!enLinea"
                class="flex items-center gap-2 border-b bg-muted px-4 py-1.5 text-xs md:px-6"
                role="status"
            >
                <WifiOff class="size-3.5 shrink-0" />
                <span>
                    Sin conexión.
                    <template v-if="page.props.auth.user?.esAdmin">
                        Lo que guardaste
                        <Link :href="dispositivo()" class="underline"
                            >en este dispositivo</Link
                        >
                        se puede escuchar igual.
                    </template>
                </span>
            </div>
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
