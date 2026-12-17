<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

/**
 * La carátula de un álbum, siempre cuadrada. Sin imagen muestra el loto, para
 * que la grilla no tenga huecos.
 */
defineProps<{
    src: string | null;
    alt?: string;
}>();
</script>

<template>
    <div
        class="relative aspect-square w-full overflow-hidden rounded-md bg-muted shadow-sm"
    >
        <img
            v-if="src"
            :src="src"
            :alt="alt ?? ''"
            loading="lazy"
            class="absolute inset-0 size-full object-cover"
        />
        <div
            v-else
            class="absolute inset-0 flex items-center justify-center text-muted-foreground/40"
        >
            <AppLogoIcon class="size-1/2 opacity-40" />
        </div>
    </div>
</template>
