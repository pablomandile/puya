<script setup lang="ts">
/**
 * La marca de Puya: una flor de loto y, en primer plano, dos manos unidas en
 * oración. «Puya» es como se conocen las ceremonias de oraciones cantadas en el
 * budismo tradicional.
 *
 * Es una imagen a color, sin fondo: sale de resources/marca/logo-original.png
 * con resources/marca/generar-iconos.php, que le saca el negro. El tamaño lo
 * pone quien la usa (size-*); para un uso apagado, como el hueco de una
 * carátula que falta, opacity-*.
 *
 * El ?v= va con los íconos: el CDN cachea 7 días las URLs fijas.
 */
</script>

<template>
    <img
        src="/img/logo-256.png?v=2"
        alt=""
        width="256"
        height="256"
        draggable="false"
        class="object-contain select-none"
    />
</template>
