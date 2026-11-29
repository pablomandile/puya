<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Cloud,
    Disc3,
    MicVocal,
    Music,
    Smartphone,
    Upload,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import NavPlaylists from '@/components/playlists/NavPlaylists.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { canciones, dispositivo, inicio, interpretes } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const biblioteca = computed<NavItem[]>(() => [
    {
        title: 'Álbumes',
        href: inicio(),
        icon: Disc3,
        // Dentro de un álbum se sigue estando en «Álbumes».
        isActive: isCurrentUrl(inicio()) || isCurrentOrParentUrl('/albums/'),
    },
    { title: 'Intérpretes', href: interpretes(), icon: MicVocal },
    { title: 'Canciones', href: canciones(), icon: Music },
]);

const administracion = computed<NavItem[]>(() =>
    page.props.auth.user?.esAdmin
        ? [
              {
                  title: 'Subir CD',
                  href: SubirController.index(),
                  icon: Upload,
              },
              {
                  title: 'Nube',
                  href: NubeController.index(),
                  icon: Cloud,
                  isActive: isCurrentOrParentUrl('/admin/nube'),
              },
              {
                  title: 'En este dispositivo',
                  href: dispositivo(),
                  icon: Smartphone,
              },
              {
                  title: 'Usuarios',
                  href: UsuariosController.index(),
                  icon: Users,
              },
          ]
        : [],
);
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <!-- Del mismo alto que la barra de reproducción: arriba se lee como una sola franja. -->
        <SidebarHeader class="h-16 justify-center border-b">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="inicio()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-2 py-2">
            <NavMain titulo="Biblioteca" :items="biblioteca" />
            <NavPlaylists />
            <NavMain
                v-if="administracion.length"
                titulo="Administración"
                :items="administracion"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
</template>
