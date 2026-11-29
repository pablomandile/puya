<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Cloud, Library, Upload, Users } from '@lucide/vue';
import { computed } from 'vue';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { inicio } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Biblioteca', href: inicio(), icon: Library },
    ...(page.props.auth.user?.esAdmin
        ? [
              {
                  title: 'Subir CD',
                  href: SubirController.index(),
                  icon: Upload,
              },
              { title: 'Nube', href: NubeController.index(), icon: Cloud },
              {
                  title: 'Usuarios',
                  href: UsuariosController.index(),
                  icon: Users,
              },
          ]
        : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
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

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
