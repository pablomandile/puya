<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    ATAJOS_DE_PAUSA,
    MAXIMO_DE_UNA_PAUSA,
    textoDePausa,
} from '@/lib/pausa';

/**
 * Elegir cuánto dura una pausa: los atajos (un toque y listo) o «Otro», en
 * minutos y segundos. Sirve para crear una pausa nueva y para cambiarle el
 * tiempo a una que ya está. El botón que lo abre lo pone quien lo usa.
 */
const props = withDefaults(
    defineProps<{
        titulo: string;
        /** El tiempo de la pausa que se edita; al crear, el que se propone. */
        segundos?: number;
        align?: 'start' | 'center' | 'end';
    }>(),
    { segundos: 10, align: 'center' },
);

const emit = defineEmits<{ elegir: [segundos: number] }>();

const abierto = ref(false);
const minutos = ref(0);
const segundos = ref(0);

watch(abierto, (a) => {
    if (a) {
        minutos.value = Math.floor(props.segundos / 60);
        segundos.value = props.segundos % 60;
    }
});

const total = () =>
    Math.floor(Number(minutos.value) || 0) * 60 +
    Math.floor(Number(segundos.value) || 0);

const valido = () => total() >= 1 && total() <= MAXIMO_DE_UNA_PAUSA;

const elegir = (s: number) => {
    abierto.value = false;
    emit('elegir', s);
};
</script>

<template>
    <Popover v-model:open="abierto">
        <PopoverTrigger as-child>
            <slot />
        </PopoverTrigger>
        <PopoverContent
            class="w-64 space-y-3 p-3"
            :align="align"
            data-test="editor-de-pausa"
        >
            <p class="text-sm font-medium">{{ titulo }}</p>

            <div class="grid grid-cols-3 gap-1.5">
                <Button
                    v-for="a in ATAJOS_DE_PAUSA"
                    :key="a"
                    type="button"
                    size="sm"
                    :variant="a === props.segundos ? 'default' : 'outline'"
                    class="tabular-nums"
                    :data-test="`atajo-${a}`"
                    @click="elegir(a)"
                >
                    {{ textoDePausa(a) }}
                </Button>
            </div>

            <form
                class="flex items-end gap-2 border-t pt-3"
                @submit.prevent="valido() && elegir(total())"
            >
                <label class="grid flex-1 gap-1 text-xs text-muted-foreground">
                    Minutos
                    <input
                        v-model="minutos"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        max="60"
                        class="h-8 w-full rounded-md border border-input bg-transparent px-2 text-sm text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        data-test="pausa-minutos"
                    />
                </label>
                <label class="grid flex-1 gap-1 text-xs text-muted-foreground">
                    Segundos
                    <input
                        v-model="segundos"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        max="59"
                        class="h-8 w-full rounded-md border border-input bg-transparent px-2 text-sm text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        data-test="pausa-segundos"
                    />
                </label>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="!valido()"
                    data-test="pausa-listo"
                >
                    Listo
                </Button>
            </form>
            <p class="text-xs text-muted-foreground">
                De 1 segundo a 60 minutos.
            </p>
        </PopoverContent>
    </Popover>
</template>
