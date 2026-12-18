<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useReproductor } from '@/composables/useReproductor';
import { duracion, leerTiempo } from '@/lib/formato';
import type { TemaDePlaylist } from '@/types/catalogo';

/**
 * Cortar un tema de una playlist en dos, o ajustar dónde empieza y termina
 * una parte. Los tiempos son del archivo: «12:30» es el minuto 12:30 del tema,
 * aunque la parte arranque más adelante. El MP3 no se toca.
 *
 * - dividir: el tiempo del corte, escrito o «el momento que está sonando».
 * - ajustar: desde y hasta de una parte; y, si la sigue otra, unirlas.
 *
 * El botón que lo abre lo pone quien lo usa.
 */
const props = withDefaults(
    defineProps<{
        tema: TemaDePlaylist;
        modo: 'dividir' | 'ajustar';
        align?: 'start' | 'center' | 'end';
    }>(),
    { align: 'end' },
);

const emit = defineEmits<{
    dividir: [en: number];
    ajustar: [desde: number, hasta: number];
    unir: [];
}>();

const { actual, cancion, transcurrido } = useReproductor();

const abierto = ref(false);
const corte = ref('');
const desde = ref('');
const hasta = ref('');

/** El tramo que hoy suena, en segundos del archivo. */
const inicio = computed(() => props.tema.desde ?? 0);
const fin = computed(
    () => props.tema.hasta ?? props.tema.duracionTema ?? props.tema.duracion,
);

watch(abierto, (a) => {
    if (!a) {
        return;
    }

    const medio = Math.round((inicio.value + (fin.value ?? 0)) / 2);
    corte.value = duracion(medio);
    desde.value = duracion(inicio.value);
    hasta.value = duracion(fin.value);
});

/** Este tema es el que está sonando: se puede cortar donde va. */
const suena = computed(
    () => actual.value?.item === props.tema.item && cancion.value !== null,
);

const usarElMomento = () => {
    corte.value = duracion(Math.round(inicio.value + transcurrido.value));
};

const segundosDelCorte = computed(() => leerTiempo(corte.value));

/** Por qué no se puede cortar ahí (o null si se puede). */
const problemaDelCorte = computed(() => {
    const en = segundosDelCorte.value;

    if (en === null) {
        return 'Escribilo como minutos:segundos, por ejemplo 12:30.';
    }

    if (fin.value === null || en <= inicio.value || en >= fin.value) {
        return `Tiene que caer entre ${duracion(inicio.value)} y ${duracion(fin.value)}.`;
    }

    return null;
});

const problemaDelTramo = computed(() => {
    const d = leerTiempo(desde.value);
    const h = leerTiempo(hasta.value);
    const total = props.tema.duracionTema;

    if (d === null || h === null) {
        return 'Escribilos como minutos:segundos, por ejemplo 12:30.';
    }

    if (d >= h) {
        return 'El inicio tiene que ser antes que el fin.';
    }

    if (total !== null && h > total) {
        return `El tema dura ${duracion(total)}: el fin no puede pasarse.`;
    }

    return null;
});

const dividir = () => {
    if (problemaDelCorte.value || segundosDelCorte.value === null) {
        return;
    }

    abierto.value = false;
    emit('dividir', segundosDelCorte.value);
};

const ajustar = () => {
    const d = leerTiempo(desde.value);
    const h = leerTiempo(hasta.value);

    if (problemaDelTramo.value || d === null || h === null) {
        return;
    }

    abierto.value = false;
    emit('ajustar', d, h);
};

const unir = () => {
    abierto.value = false;
    emit('unir');
};

const claseDelCampo =
    'h-8 w-full rounded-md border border-input bg-transparent px-2 text-sm text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <Popover v-model:open="abierto">
        <PopoverTrigger as-child>
            <slot />
        </PopoverTrigger>
        <PopoverContent
            class="w-72 p-3"
            :align="align"
            data-test="editor-de-tramo"
            @click.stop
        >
            <form
                v-if="modo === 'dividir'"
                class="space-y-3"
                @submit.prevent="dividir"
            >
                <div>
                    <p class="text-sm font-medium">
                        Dividir «{{ tema.titulo }}»
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Queda en dos partes, y entre las dos podés poner una
                        pausa. El archivo no se toca.
                    </p>
                </div>

                <label class="grid gap-1 text-xs text-muted-foreground">
                    Cortar en (minutos:segundos)
                    <input
                        v-model="corte"
                        type="text"
                        inputmode="numeric"
                        placeholder="12:30"
                        :class="claseDelCampo"
                        data-test="tramo-corte"
                    />
                </label>

                <Button
                    v-if="suena"
                    type="button"
                    size="sm"
                    variant="outline"
                    class="w-full"
                    data-test="tramo-ahora"
                    @click="usarElMomento"
                >
                    Usar el momento que está sonando
                </Button>

                <p
                    v-if="problemaDelCorte"
                    class="text-xs text-destructive"
                    data-test="tramo-problema"
                >
                    {{ problemaDelCorte }}
                </p>

                <Button
                    type="submit"
                    size="sm"
                    class="w-full"
                    :disabled="problemaDelCorte !== null"
                    data-test="tramo-dividir"
                >
                    Dividir
                </Button>
            </form>

            <form v-else class="space-y-3" @submit.prevent="ajustar">
                <div>
                    <p class="text-sm font-medium">
                        «{{ tema.titulo }}», parte {{ tema.parte }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Dónde empieza y dónde termina, en el tiempo del tema
                        entero ({{ duracion(tema.duracionTema) }}).
                    </p>
                </div>

                <div class="flex gap-2">
                    <label
                        class="grid flex-1 gap-1 text-xs text-muted-foreground"
                    >
                        Desde
                        <input
                            v-model="desde"
                            type="text"
                            inputmode="numeric"
                            :class="claseDelCampo"
                            data-test="tramo-desde"
                        />
                    </label>
                    <label
                        class="grid flex-1 gap-1 text-xs text-muted-foreground"
                    >
                        Hasta
                        <input
                            v-model="hasta"
                            type="text"
                            inputmode="numeric"
                            :class="claseDelCampo"
                            data-test="tramo-hasta"
                        />
                    </label>
                </div>

                <p
                    v-if="problemaDelTramo"
                    class="text-xs text-destructive"
                    data-test="tramo-problema"
                >
                    {{ problemaDelTramo }}
                </p>

                <Button
                    type="submit"
                    size="sm"
                    class="w-full"
                    :disabled="problemaDelTramo !== null"
                    data-test="tramo-guardar"
                >
                    Guardar
                </Button>

                <Button
                    v-if="tema.continua"
                    type="button"
                    size="sm"
                    variant="outline"
                    class="w-full"
                    data-test="tramo-unir"
                    @click="unir"
                >
                    Unir con la parte siguiente
                </Button>
            </form>
        </PopoverContent>
    </Popover>
</template>
