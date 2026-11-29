<script setup lang="ts">
import { computed, ref } from 'vue';
import { useReproductor } from '@/composables/useReproductor';
import { duracion as formatear } from '@/lib/formato';

/**
 * Cuánto va, cuánto dura y la barra para adelantar. La usan el visor de
 * escritorio (en línea) y el reproductor expandido del celular (apilada: la
 * barra arriba y los tiempos abajo, con área táctil más alta).
 */
const props = withDefaults(defineProps<{ apilada?: boolean }>(), {
    apilada: false,
});

const { transcurrido, duracion, trayendo, esperando, adelantar } =
    useReproductor();

/** Mientras se arrastra, el tiempo sigue al dedo y no al audio. */
const arrastrando = ref<number | null>(null);
const posicion = computed(() => arrastrando.value ?? transcurrido.value);
const total = computed(() => duracion.value ?? 0);
const avance = computed(() =>
    total.value > 0 ? Math.min(100, (posicion.value / total.value) * 100) : 0,
);

const alArrastrar = (e: Event) => {
    arrastrando.value = Number((e.target as HTMLInputElement).value);
};

const alSoltar = (e: Event) => {
    adelantar(Number((e.target as HTMLInputElement).value));
    arrastrando.value = null;
};
</script>

<template>
    <div
        :class="
            props.apilada
                ? 'grid grid-cols-2 gap-y-1'
                : 'mt-0.5 flex items-center gap-2'
        "
    >
        <span
            class="text-muted-foreground tabular-nums"
            :class="
                props.apilada
                    ? 'order-2 text-xs'
                    : 'hidden w-9 shrink-0 text-right text-[11px] sm:inline'
            "
            data-test="transcurrido"
            >{{ formatear(posicion) }}</span
        >
        <div
            class="relative flex items-center"
            :class="props.apilada ? 'order-1 col-span-2 h-6' : 'h-3 flex-1'"
        >
            <div
                class="pointer-events-none absolute inset-x-0 overflow-hidden rounded-full bg-foreground/15"
                :class="props.apilada ? 'h-1.5' : 'h-1'"
            >
                <div
                    class="h-full bg-foreground/70"
                    :class="{ 'animate-pulse': esperando }"
                    :style="{ width: `${avance}%` }"
                />
            </div>
            <input
                type="range"
                min="0"
                :max="Math.max(total, 1)"
                step="1"
                :value="posicion"
                :disabled="!total || trayendo"
                aria-label="Posición en el tema"
                :aria-valuetext="`${formatear(posicion)} de ${formatear(total)}`"
                class="absolute inset-0 w-full cursor-pointer opacity-0 disabled:cursor-default"
                @input="alArrastrar"
                @change="alSoltar"
            />
        </div>
        <span
            class="text-muted-foreground tabular-nums"
            :class="
                props.apilada
                    ? 'order-3 text-right text-xs'
                    : 'hidden w-9 shrink-0 text-[11px] sm:inline'
            "
            data-test="duracion"
            >{{ formatear(duracion) }}</span
        >
    </div>
</template>
