<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeftRight, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import LugarActualController from '@/actions/App/Http/Controllers/LugarActualController';
import LogoDeLugar from '@/components/lugares/LogoDeLugar.vue';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

/**
 * Arriba en la barra: dónde está y con qué rol. Quien va a varios lugares lo
 * cambia desde acá. El superadmin ve todo: no está «en» ningún lugar.
 */
const page = usePage();
const usuario = computed(() => page.props.auth.user);

const NOMBRE_DEL_ROL = {
    coordinador: 'Coordinador',
    editor: 'Editor',
    admin: 'Admin',
} as const;
</script>

<template>
    <SidebarGroup v-if="usuario" class="px-2 py-0">
        <SidebarMenu>
            <SidebarMenuItem v-if="usuario.esSuperadmin">
                <SidebarMenuButton
                    size="lg"
                    tooltip="Superadmin: ves todo"
                    data-test="lugar-actual"
                >
                    <ShieldCheck class="text-primary" />
                    <span class="grid min-w-0 leading-tight">
                        <span class="truncate font-medium">Superadmin</span>
                        <span class="truncate text-xs text-muted-foreground"
                            >Ves todos los lugares</span
                        >
                    </span>
                </SidebarMenuButton>
            </SidebarMenuItem>
            <SidebarMenuItem v-else-if="usuario.lugarActual">
                <SidebarMenuButton
                    size="lg"
                    :as-child="usuario.variosLugares"
                    :tooltip="`Estás en ${usuario.lugarActual.nombre}`"
                    data-test="lugar-actual"
                >
                    <component
                        :is="usuario.variosLugares ? Link : 'div'"
                        :href="
                            usuario.variosLugares
                                ? LugarActualController.elegir().url
                                : undefined
                        "
                        class="flex w-full items-center gap-2"
                    >
                        <LogoDeLugar
                            :lugar="usuario.lugarActual"
                            :alto="24"
                            :ancho="32"
                        />
                        <span class="grid min-w-0 flex-1 leading-tight">
                            <span class="truncate font-medium">{{
                                usuario.lugarActual.nombre
                            }}</span>
                            <span
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ NOMBRE_DEL_ROL[usuario.rol] }}
                                <template v-if="usuario.variosLugares">
                                    · Cambiar</template
                                >
                            </span>
                        </span>
                        <ArrowLeftRight
                            v-if="usuario.variosLugares"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </component>
                </SidebarMenuButton>
            </SidebarMenuItem>
            <SidebarMenuItem v-else-if="usuario.variosLugares">
                <SidebarMenuButton as-child data-test="lugar-actual">
                    <Link :href="LugarActualController.elegir()">
                        <ArrowLeftRight />
                        <span>Elegí dónde estás</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
