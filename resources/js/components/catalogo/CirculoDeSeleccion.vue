<script setup lang="ts">
import { Check } from '@lucide/vue';

/** El círculo de cada fila en el modo selección del celular. */
defineProps<{ elegida: boolean }>();
</script>

<template>
    <span
        class="inline-flex size-5 shrink-0 items-center justify-center rounded-full border-2 transition-colors"
        :class="
            elegida
                ? 'border-primary bg-primary text-primary-foreground'
                : 'border-muted-foreground/50'
        "
        aria-hidden="true"
        data-test="circulo-seleccion"
    >
        <Check v-if="elegida" class="size-3.5" :stroke-width="3" />
    </span>
</template>
