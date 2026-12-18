<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { cn } from '@/lib/utils';

/**
 * El logo de un lugar, o el pin de siempre si no tiene. Es decorativo: el
 * nombre siempre va al lado, así que la imagen no lleva texto alternativo.
 */
defineProps<{
    lugar: { nombre: string; logo: string | null };
    class?: string;
}>();
</script>

<template>
    <img
        v-if="lugar.logo"
        :src="lugar.logo"
        alt=""
        :class="cn('size-5 shrink-0 rounded-sm object-contain', $props.class)"
        data-test="logo-de-lugar"
    />
    <span
        v-else
        :class="
            cn(
                'flex size-5 shrink-0 items-center justify-center text-muted-foreground',
                $props.class,
            )
        "
        aria-hidden="true"
    >
        <MapPin class="size-[70%]" />
    </span>
</template>
