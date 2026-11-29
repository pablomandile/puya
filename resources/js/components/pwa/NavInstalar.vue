<script setup lang="ts">
import { Download } from '@lucide/vue';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { usePwaInstall } from '@/composables/usePwaInstall';

/** «Instalar app» en el pie del menú: siempre a mano, aunque se cierre la barra. */
const { sePuedeInstalar, instalar } = usePwaInstall();
</script>

<template>
    <SidebarMenu v-if="sePuedeInstalar">
        <SidebarMenuItem>
            <SidebarMenuButton
                tooltip="Instalar app"
                data-test="menu-instalar"
                @click="instalar"
            >
                <Download />
                <span>Instalar app</span>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
