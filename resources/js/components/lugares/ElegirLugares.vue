<script setup lang="ts">
import { computed } from 'vue';
import LogoDeLugar from '@/components/lugares/LogoDeLugar.vue';
import type { Lugar } from '@/types/lugares';

/**
 * Casillas para elegir lugares, agrupadas en Centros y Anexos. Lo usan el
 * registro, la espera y el admin.
 */
const props = defineProps<{
    lugares: Lugar[];
    disabled?: boolean;
}>();

const elegidos = defineModel<number[]>({ required: true });

const grupos = computed(() =>
    [
        {
            titulo: 'Centros',
            lugares: props.lugares.filter((l) => l.tipo === 'centro'),
        },
        {
            titulo: 'Anexos',
            lugares: props.lugares.filter((l) => l.tipo === 'anexo'),
        },
    ].filter((g) => g.lugares.length > 0),
);

const alternar = (id: number, si: boolean) => {
    elegidos.value = si
        ? [...new Set([...elegidos.value, id])]
        : elegidos.value.filter((e) => e !== id);
};
</script>

<template>
    <div class="space-y-3" data-test="elegir-lugares">
        <fieldset v-for="g in grupos" :key="g.titulo" class="space-y-1.5">
            <legend
                class="mb-1 text-xs font-medium text-muted-foreground uppercase"
            >
                {{ g.titulo }}
            </legend>
            <label
                v-for="l in g.lugares"
                :key="l.id"
                class="flex cursor-pointer items-center gap-2 rounded-md px-1 py-1 text-sm hover:bg-accent"
            >
                <input
                    type="checkbox"
                    class="size-4 accent-primary"
                    :value="l.id"
                    :checked="elegidos.includes(l.id)"
                    :disabled="disabled"
                    :data-test="`lugar-${l.id}`"
                    @change="
                        alternar(
                            l.id,
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <LogoDeLugar :lugar="l" />
                <span class="min-w-0 truncate">{{ l.nombre }}</span>
            </label>
        </fieldset>
    </div>
</template>
