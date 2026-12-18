<script setup lang="ts">
import { Lock, MapPin } from '@lucide/vue';
import { computed } from 'vue';

/**
 * Dónde se ve una playlist o un script. Mientras no esté en ningún lugar, lo
 * ven solo su dueño y los admins, y se lo dice con un candado: quien lo armó
 * tiene que saber que los demás no lo ven todavía.
 */
const props = defineProps<{
    seVeEn: string[];
    /** «la playlist» / «la carpeta» / «el script». */
    que: 'playlist' | 'carpeta' | 'script';
}>();

const explicacion = computed(
    () =>
        ({
            playlist:
                'Esta playlist la ven solo vos y los administradores. Para que la vean otros lugares, pedile a un admin que la habilite.',
            carpeta:
                'Esta carpeta la ven solo vos y los administradores. Para que la vean otros lugares, pedile a un admin que la habilite.',
            script: 'Este script lo ven solo vos y los administradores. Para que lo vean otros lugares, pedile a un admin que lo habilite.',
        })[props.que],
);
</script>

<template>
    <span
        v-if="seVeEn.length === 0"
        class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-amber-500/40 bg-amber-500/10 px-2.5 py-0.5 text-xs text-amber-700 dark:text-amber-400"
        :title="explicacion"
        data-test="aviso-privada"
    >
        <Lock class="size-3.5 shrink-0" />
        <span class="truncate">Solo vos y los admins</span>
    </span>
    <span
        v-else
        class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-border px-2.5 py-0.5 text-xs text-muted-foreground"
        :title="`Se ve en: ${seVeEn.join(', ')}`"
        data-test="se-ve-en"
    >
        <MapPin class="size-3.5 shrink-0" />
        <span class="truncate">Se ve en: {{ seVeEn.join(', ') }}</span>
    </span>
</template>
