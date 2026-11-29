<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Search, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { buscar } from '@/routes';

/**
 * La caja de búsqueda. Busca mientras se escribe (con una pausa, para no pedir
 * una página por letra) y muestra los resultados en la página «Buscar».
 *
 * Vive en el layout, que no se desmonta al navegar: por eso el texto se
 * sincroniza con la URL y se limpia al salir de los resultados.
 */
const props = withDefaults(
    defineProps<{
        /** El atajo «/» enfoca sólo la caja de la barra, no la de la página. */
        conAtajo?: boolean;
    }>(),
    { conAtajo: false },
);

const PAUSA_MS = 300;

const page = usePage();
const enResultados = computed(() => page.component === 'biblioteca/Buscar');
const qDeLaPagina = () =>
    enResultados.value ? String(page.props.q ?? '') : '';

const texto = ref(qDeLaPagina());
const caja = ref<HTMLInputElement | null>(null);
let pendiente: ReturnType<typeof setTimeout> | undefined;

watch(
    () => page.url,
    () => {
        // Fuera de los resultados la caja queda vacía. Dentro, mientras
        // alguien escribe, la URL lo sigue a él y no al revés.
        if (!enResultados.value || document.activeElement !== caja.value) {
            texto.value = qDeLaPagina();
        }
    },
);

const ir = () => {
    clearTimeout(pendiente);
    const q = texto.value.trim();

    // Fuera de los resultados, una letra sola todavía no lleva a ningún lado.
    if (q.length < 2 && !enResultados.value) {
        return;
    }

    router.get(
        buscar.url(),
        { q },
        {
            preserveState: true,
            // Cada letra no es una página nueva en el historial.
            replace: enResultados.value,
        },
    );
};

const alEscribir = () => {
    clearTimeout(pendiente);
    pendiente = setTimeout(ir, PAUSA_MS);
};

const limpiar = () => {
    texto.value = '';
    caja.value?.focus();

    if (enResultados.value) {
        ir();
    }
};

const atajo = (e: KeyboardEvent) => {
    const destino = e.target as HTMLElement | null;
    const escribiendo =
        destino?.closest(
            'input, textarea, select, [contenteditable="true"]',
        ) !== null;

    if (e.key === '/' && !escribiendo && !e.ctrlKey && !e.metaKey) {
        e.preventDefault();
        caja.value?.focus();
        caja.value?.select();
    }
};

onMounted(() => {
    if (props.conAtajo) {
        window.addEventListener('keydown', atajo);
    }
});

onBeforeUnmount(() => {
    clearTimeout(pendiente);
    window.removeEventListener('keydown', atajo);
});
</script>

<template>
    <form role="search" class="relative" @submit.prevent="ir">
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <input
            ref="caja"
            v-model="texto"
            type="search"
            name="q"
            autocomplete="off"
            placeholder="Buscar"
            aria-label="Buscar álbumes, intérpretes y canciones"
            class="h-9 w-full rounded-md border border-input bg-background pr-8 pl-8 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-search-cancel-button]:hidden"
            @input="alEscribir"
            @keydown.esc="limpiar"
        />
        <button
            v-if="texto"
            type="button"
            class="absolute top-1/2 right-1.5 flex size-6 -translate-y-1/2 items-center justify-center rounded text-muted-foreground hover:text-foreground"
            aria-label="Borrar la búsqueda"
            @click="limpiar"
        >
            <X class="size-3.5" />
        </button>
    </form>
</template>
