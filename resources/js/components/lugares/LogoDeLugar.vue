<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

/**
 * El logo de un lugar, o el pin de siempre si no tiene. Es decorativo: el
 * nombre siempre va al lado, así que la imagen no lleva texto alternativo.
 *
 * La caja toma la forma del logo: uno ancho y bajito se ve ancho, no como una
 * franja finita adentro de un cuadrado. Se agranda todo lo que entre en
 * `alto` × `ancho` (en px), sin pasarse del ancho de lo que lo contiene. El
 * pin, que no tiene forma propia, es un cuadrado de `alto`.
 */
const props = withDefaults(
    defineProps<{
        lugar: { nombre: string; logo: string | null };
        /** El alto máximo, en px. */
        alto?: number;
        /** El ancho máximo, en px. */
        ancho?: number;
        class?: string;
    }>(),
    { alto: 20, ancho: 80, class: undefined },
);

/** Ancho / alto de la imagen; hasta que carga, cuadrada. */
const proporcion = ref(1);

watch(
    () => props.lugar.logo,
    () => (proporcion.value = 1),
);

const alCargar = (e: Event) => {
    const img = e.target as HTMLImageElement;

    if (img.naturalWidth > 0 && img.naturalHeight > 0) {
        proporcion.value = img.naturalWidth / img.naturalHeight;
    }
};

const medidas = computed(() => ({
    width: `min(100%, ${props.ancho}px, ${props.alto * proporcion.value}px)`,
    aspectRatio: String(proporcion.value),
}));
</script>

<template>
    <img
        v-if="lugar.logo"
        :src="lugar.logo"
        alt=""
        :style="medidas"
        :class="cn('h-auto shrink-0 rounded-sm object-contain', props.class)"
        data-test="logo-de-lugar"
        @load="alCargar"
    />
    <span
        v-else
        :style="{ width: `${alto}px`, height: `${alto}px` }"
        :class="
            cn(
                'flex shrink-0 items-center justify-center text-muted-foreground',
                props.class,
            )
        "
        aria-hidden="true"
    >
        <MapPin class="size-[70%]" />
    </span>
</template>
