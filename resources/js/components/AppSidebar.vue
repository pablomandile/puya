<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChartColumn,
    DatabaseBackup,
    Cloud,
    Disc3,
    History,
    MapPin,
    MicVocal,
    Music,
    Smartphone,
    Upload,
    Users,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import ActividadController from '@/actions/App/Http/Controllers/Admin/ActividadController';
import BackupsController from '@/actions/App/Http/Controllers/Admin/BackupsController';
import EstadisticasController from '@/actions/App/Http/Controllers/Admin/EstadisticasController';
import LugaresController from '@/actions/App/Http/Controllers/Admin/LugaresController';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavLugarActual from '@/components/lugares/NavLugarActual.vue';
import NavManual from '@/components/NavManual.vue';
import NavUser from '@/components/NavUser.vue';
import NavPlaylists from '@/components/playlists/NavPlaylists.vue';
import NavInstalar from '@/components/pwa/NavInstalar.vue';
import NavScripts from '@/components/scripts/NavScripts.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { canciones, dispositivo, inicio, interpretes } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

/*
 * En el celular el menú es un cajón encima de todo. Navegar en una SPA no lo
 * desmonta: sin esto, al elegir una sección la página nueva carga detrás y el
 * menú queda tapándola (skill overlays-al-navegar).
 */
const { setOpenMobile } = useSidebar();
let dejarDeEscuchar: (() => void) | undefined;
onMounted(() => {
    dejarDeEscuchar = router.on('navigate', () => setOpenMobile(false));
});
onBeforeUnmount(() => dejarDeEscuchar?.());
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

/*
 * La nube y todos los lugares son del superadmin. El admin de un Centro sube
 * CDs y ve las personas y lo que se ve en su Centro. Guardar sin conexión:
 * editor o admin del lugar donde está.
 */
const administracion = computed<NavItem[]>(() => {
    const usuario = page.props.auth.user;

    if (!usuario) {
        return [];
    }

    const items: NavItem[] = [];

    if (usuario.esAdmin) {
        items.push({
            title: 'Subir CD',
            href: SubirController.index(),
            icon: Upload,
        });
    }

    if (usuario.esSuperadmin) {
        items.push({
            title: 'Nube',
            href: NubeController.index(),
            icon: Cloud,
            isActive: isCurrentOrParentUrl('/admin/nube'),
        });
    }

    if (usuario.puedeGuardarSinConexion) {
        items.push({
            title: 'En este dispositivo',
            href: dispositivo(),
            icon: Smartphone,
        });
    }

    if (usuario.esAdmin) {
        items.push({
            title: 'Usuarios',
            href: UsuariosController.index(),
            icon: Users,
        });
    }

    if (usuario.esSuperadmin) {
        items.push({
            title: 'Lugares',
            href: LugaresController.index(),
            icon: MapPin,
            isActive: isCurrentOrParentUrl('/admin/lugares'),
        });
        items.push({
            title: 'Actividad',
            href: ActividadController.index(),
            icon: History,
        });
        items.push({
            title: 'Estadísticas',
            href: EstadisticasController.index(),
            icon: ChartColumn,
        });
        items.push({
            title: 'Backups',
            href: BackupsController.index(),
            icon: DatabaseBackup,
            isActive: isCurrentOrParentUrl('/admin/backups'),
        });
    } else if (usuario.esAdmin && usuario.lugarActual) {
        items.push({
            title: `Qué se ve en ${usuario.lugarActual.nombre}`,
            href: LugaresController.show(usuario.lugarActual.id),
            icon: MapPin,
            isActive: isCurrentOrParentUrl('/admin/lugares'),
        });
    }

    return items;
});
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
            <NavLugarActual />
            <NavMain titulo="Biblioteca" :items="biblioteca" />
            <NavPlaylists />
            <NavScripts />
            <NavMain
                v-if="administracion.length"
                titulo="Administración"
                :items="administracion"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavManual />
            <NavInstalar />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
</template>
