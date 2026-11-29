<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { useId } from 'vue';

/**
 * La marca de Puya: una flor de loto y, en primer plano, dos manos unidas en
 * oración. «Puya» es como se conocen las ceremonias de oraciones cantadas en el
 * budismo tradicional.
 *
 * Es de un solo color (currentColor) para que funcione sobre cualquier fondo: el
 * loto va más tenue y las manos plenas. Para separarlas no se dibuja un borde
 * del color del fondo —que habría que adivinar en cada lugar donde se usa—,
 * sino que se le recorta al loto un margen alrededor de las manos con una
 * máscara. Los ids salen de useId() porque puede haber varios logos en la misma
 * página.
 */
defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

const idLoto = `puya-loto-${useId()}`;
const idManos = `puya-manos-${useId()}`;

const manos =
    'M24 9C26.8 11 28.3 15.5 28.9 21C29.4 25 30.4 28.5 30.4 31.5C30.4 34.5 29 36.5 28.2 38.5L29.6 44.5H18.4L19.8 38.5C19 36.5 17.6 34.5 17.6 31.5C17.6 28.5 18.6 25 19.1 21C19.7 15.5 21.2 11 24 9Z';

// Las manos van al 82%, ancladas abajo: más grandes tapaban el pétalo central.
const escala = 'matrix(0.82 0 0 0.82 4.32 7.92)';
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 48 48"
        :class="className"
        v-bind="$attrs"
    >
        <defs>
            <mask :id="idLoto">
                <rect width="48" height="48" fill="white" />
                <path
                    :d="manos"
                    :transform="escala"
                    fill="black"
                    stroke="black"
                    stroke-width="3.5"
                    stroke-linejoin="round"
                />
            </mask>
            <mask :id="idManos">
                <rect width="48" height="48" fill="white" />
                <g :transform="escala">
                    <!-- Donde se juntan las palmas. -->
                    <path
                        d="M24 11.5V24.5M24 34.5V38.6"
                        stroke="black"
                        stroke-width="1.1"
                        stroke-linecap="round"
                    />
                    <!-- Pulgares, dedos y el puño de las mangas. -->
                    <path
                        d="M21 34.6C21.5 30.6 22.4 27.2 23.5 24.8M27 34.6C26.5 30.6 25.6 27.2 24.5 24.8M26.3 14V20.5M27.7 17.5V22.5M21.7 14V20.5M20.3 17.5V22.5M19.2 39.4H28.8"
                        fill="none"
                        stroke="black"
                        stroke-width="0.9"
                        stroke-linecap="round"
                    />
                </g>
            </mask>
        </defs>

        <g fill="currentColor" opacity="0.5" :mask="`url(#${idLoto})`">
            <!-- Pétalos: el central, los dos interiores y los dos de afuera. -->
            <path d="M24 5C30 13 30 27 24 38C18 27 18 13 24 5Z" />
            <path d="M24 38C14 34 10 24 11 14C17 18 22 26 24 38Z" />
            <path d="M24 38C34 34 38 24 37 14C31 18 26 26 24 38Z" />
            <path d="M24 39C13 40 5 34 2 26C10 25 19 30 24 39Z" />
            <path d="M24 39C35 40 43 34 46 26C38 25 29 30 24 39Z" />
        </g>

        <g :mask="`url(#${idManos})`">
            <path fill="currentColor" :d="manos" :transform="escala" />
        </g>
    </svg>
</template>
