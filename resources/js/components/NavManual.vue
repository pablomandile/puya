<script setup lang="ts">
import { BookOpen } from '@lucide/vue';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { manual } from '@/routes';

/**
 * «Manual de uso» en el pie del menú, para todos. Es una página aparte (no
 * Inertia, para imprimirla tal cual), así que va con un <a> común y en otra
 * pestaña: la música sigue sonando en esta.
 */
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <SidebarMenuButton tooltip="Manual de uso" as-child>
                <a
                    :href="manual().url"
                    target="_blank"
                    rel="noopener"
                    data-test="menu-manual"
                >
                    <BookOpen />
                    <span>Manual de uso</span>
                </a>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
