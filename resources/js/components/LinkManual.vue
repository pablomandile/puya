<script setup lang="ts">
import { BookOpen } from '@lucide/vue';
import { manual } from '@/routes';

/** El link al manual en las pantallas de ingreso: se puede leer antes de tener cuenta. */
</script>

<template>
    <p class="text-center text-xs text-muted-foreground">
        <a
            :href="manual().url"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 underline-offset-4 hover:text-foreground hover:underline"
            data-test="link-manual"
        >
            <BookOpen class="size-3.5" />
            ¿Cómo se usa Puya? Leé el manual de uso
        </a>
    </p>
</template>
