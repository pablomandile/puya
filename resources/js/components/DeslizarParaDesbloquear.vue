<script setup lang="ts">
import { LockOpen } from '@lucide/vue';
import { onBeforeUnmount, ref, useTemplateRef } from 'vue';

/**
 * «Deslizá para desbloquear»: un riel con una manija que hay que llevar hasta
 * el final. Anda igual con el mouse, el dedo o un lápiz (Pointer Events).
 *
 * Un toque o un clic sin arrastrar no hace nada, y si se suelta antes del
 * final la manija vuelve. Con el teclado, cada flecha derecha avanza un 10 %
 * y lo avanzado se pierde a los dos segundos sin tocar nada: hacen falta
 * varias pulsaciones seguidas y deliberadas, no un roce.
 */
const emit = defineEmits<{ desbloquear: [] }>();

/** A partir de qué fracción del recorrido, al soltar, se desbloquea. */
const UMBRAL = 0.85;

const riel = useTemplateRef<HTMLElement>('riel');
const manija = useTemplateRef<HTMLElement>('manija');

/** De 0 (a la izquierda) a 1 (al final). */
const avance = ref(0);
const arrastrando = ref(false);
const listo = ref(false);

let inicioX = 0;
let inicioAvance = 0;
let olvidar: ReturnType<typeof setTimeout> | undefined;

const recorrido = () =>
    Math.max(
        1,
        (riel.value?.clientWidth ?? 0) - (manija.value?.offsetWidth ?? 0) - 8,
    );

const acotar = (n: number) => Math.min(1, Math.max(0, n));

const terminar = () => {
    clearTimeout(olvidar);
    listo.value = true;
    avance.value = 1;
    // Que se vea llegar la manija al final antes de que se vaya el velo.
    setTimeout(() => emit('desbloquear'), 150);
};

const alApretar = (e: PointerEvent) => {
    if (listo.value || (e.pointerType === 'mouse' && e.button !== 0)) {
        return;
    }

    clearTimeout(olvidar);
    manija.value?.setPointerCapture(e.pointerId);
    arrastrando.value = true;
    inicioX = e.clientX;
    inicioAvance = avance.value;
};

const alMover = (e: PointerEvent) => {
    if (!arrastrando.value) {
        return;
    }

    avance.value = acotar(inicioAvance + (e.clientX - inicioX) / recorrido());
};

const alSoltar = () => {
    if (!arrastrando.value) {
        return;
    }

    arrastrando.value = false;

    if (avance.value >= UMBRAL) {
        terminar();
    } else {
        avance.value = 0;
    }
};

const alTeclear = (e: KeyboardEvent) => {
    if (listo.value) {
        return;
    }

    if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
        avance.value = acotar(Math.round((avance.value + 0.1) * 10) / 10);
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
        avance.value = acotar(Math.round((avance.value - 0.1) * 10) / 10);
    } else if (e.key === 'Home') {
        avance.value = 0;
    } else {
        return;
    }

    e.preventDefault();

    if (avance.value >= 1) {
        terminar();

        return;
    }

    clearTimeout(olvidar);
    olvidar = setTimeout(() => (avance.value = 0), 2000);
};

const enfocar = () => manija.value?.focus();

defineExpose({ enfocar });

onBeforeUnmount(() => clearTimeout(olvidar));
</script>

<template>
    <div
        ref="riel"
        class="relative h-16 w-full max-w-xs overflow-hidden rounded-full border border-white/20 bg-white/10 p-1 shadow-lg backdrop-blur-md"
    >
        <span
            class="brillo pointer-events-none absolute inset-0 flex items-center justify-center pl-12 text-sm font-medium"
            :style="{ opacity: Math.max(0, 1 - avance * 1.8) }"
            aria-hidden="true"
            >Deslizá para desbloquear</span
        >
        <div
            ref="manija"
            role="slider"
            tabindex="0"
            aria-label="Deslizá para desbloquear"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuenow="Math.round(avance * 100)"
            :aria-valuetext="`${Math.round(avance * 100)} %`"
            class="relative flex size-14 cursor-grab touch-none items-center justify-center rounded-full bg-white text-neutral-900 shadow-md outline-none select-none focus-visible:ring-4 focus-visible:ring-white/50 active:cursor-grabbing"
            :class="{
                'transition-transform duration-200 ease-out': !arrastrando,
            }"
            :style="{ transform: `translateX(${avance * recorrido()}px)` }"
            data-test="desbloquear"
            @pointerdown="alApretar"
            @pointermove="alMover"
            @pointerup="alSoltar"
            @pointercancel="alSoltar"
            @lostpointercapture="alSoltar"
            @keydown="alTeclear"
        >
            <LockOpen class="size-6" />
        </div>
    </div>
</template>

<style scoped>
/* Un brillo que recorre el texto, como invitando a deslizar. */
.brillo {
    color: transparent;
    background: linear-gradient(
            90deg,
            rgb(255 255 255 / 0.55) 0%,
            rgb(255 255 255 / 0.55) 40%,
            #fff 50%,
            rgb(255 255 255 / 0.55) 60%,
            rgb(255 255 255 / 0.55) 100%
        )
        0 0 / 250% 100%;
    background-clip: text;
    animation: brillo 2.6s linear infinite;
}

@keyframes brillo {
    from {
        background-position: 100% 0;
    }
    to {
        background-position: -150% 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .brillo {
        animation: none;
    }
}
</style>
