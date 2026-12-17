<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import ElegirLugares from '@/components/lugares/ElegirLugares.vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import type { Lugar } from '@/types/lugares';

/** En Admin → Usuarios: a qué lugares va cada persona. */
const props = defineProps<{
    usuario: { id: number; name: string; lugares: number[] };
    lugares: Lugar[];
}>();

const abierto = ref(false);
const elegidos = ref<number[]>([]);
const guardando = ref(false);

watch(abierto, (si) => {
    if (si) {
        elegidos.value = [...props.usuario.lugares];
    }
});

const resumen = computed(() => {
    const nombres = props.lugares
        .filter((l) => props.usuario.lugares.includes(l.id))
        .map((l) => l.nombre);

    if (nombres.length === 0) {
        return 'Sin lugares';
    }

    return nombres.length <= 2
        ? nombres.join(', ')
        : `${nombres.length} lugares`;
});

const guardar = () => {
    guardando.value = true;
    router.put(
        UsuariosController.lugares.url(props.usuario.id),
        { lugares: elegidos.value },
        {
            preserveScroll: true,
            onSuccess: () => (abierto.value = false),
            onFinish: () => (guardando.value = false),
        },
    );
};
</script>

<template>
    <Popover v-model:open="abierto">
        <PopoverTrigger as-child>
            <Button
                size="sm"
                variant="outline"
                class="max-w-56"
                :class="
                    usuario.lugares.length === 0 &&
                    'border-dashed text-muted-foreground'
                "
                :aria-label="`Lugares de ${usuario.name}`"
                :data-test="`lugares-usuario-${usuario.id}`"
            >
                <MapPin class="size-4 shrink-0" />
                <span class="truncate">{{ resumen }}</span>
            </Button>
        </PopoverTrigger>
        <PopoverContent class="w-72 space-y-3" align="end">
            <p class="text-sm font-medium">Lugares de {{ usuario.name }}</p>
            <p v-if="!lugares.length" class="text-sm text-muted-foreground">
                Todavía no hay lugares. Crealos en Admin → Lugares.
            </p>
            <ElegirLugares v-else v-model="elegidos" :lugares="lugares" />
            <Button
                size="sm"
                class="w-full"
                :disabled="guardando || !lugares.length"
                data-test="guardar-lugares-usuario"
                @click="guardar"
            >
                Guardar
            </Button>
        </PopoverContent>
    </Popover>
</template>
