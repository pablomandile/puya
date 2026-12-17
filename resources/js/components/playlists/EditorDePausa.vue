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
    MAXIMO_DE_UNA_NOTA,
    MAXIMO_DE_UNA_PAUSA,
    textoDePausa,
} from '@/lib/pausa';

/**
 * Elegir cuánto dura una pausa y, si se quiere, una nota de para qué es
 * («Tiempo para acomodar el micrófono»): la nota se escribe primero, y después
 * un atajo (un toque y listo) o «Otro», en minutos y segundos. Sirve para
 * crear una pausa nueva y para cambiar una que ya está. El botón que lo abre
 * lo pone quien lo usa.
 */
const props = withDefaults(
    defineProps<{
        titulo: string;
        /** El tiempo de la pausa que se edita; al crear, el que se propone. */
        segundos?: number;
        nota?: string | null;
        align?: 'start' | 'center' | 'end';
    }>(),
    { segundos: 10, nota: null, align: 'center' },
);

const emit = defineEmits<{ elegir: [segundos: number, nota: string | null] }>();

const abierto = ref(false);
const minutos = ref(0);
const segundos = ref(0);
const nota = ref('');

watch(abierto, (a) => {
    if (a) {
        minutos.value = Math.floor(props.segundos / 60);
        segundos.value = props.segundos % 60;
        nota.value = props.nota ?? '';
    }
});

const total = () =>
    Math.floor(Number(minutos.value) || 0) * 60 +
    Math.floor(Number(segundos.value) || 0);

const valido = () => total() >= 1 && total() <= MAXIMO_DE_UNA_PAUSA;

const elegir = (s: number) => {
    abierto.value = false;
    emit('elegir', s, nota.value.trim() || null);
};
</script>

<template>
    <Popover v-model:open="abierto">
        <PopoverTrigger as-child>
            <slot />
        </PopoverTrigger>
        <PopoverContent
            class="w-72 p-3"
            :align="align"
            data-test="editor-de-pausa"
        >
            <form
                class="space-y-3"
                @submit.prevent="valido() && elegir(total())"
            >
                <p class="text-sm font-medium">{{ titulo }}</p>

                <label class="grid gap-1 text-xs text-muted-foreground">
                    Nota (opcional)
                    <input
                        v-model="nota"
                        type="text"
                        :maxlength="MAXIMO_DE_UNA_NOTA"
                        placeholder="Ej.: tiempo para acomodar el micrófono"
                        class="h-8 w-full rounded-md border border-input bg-transparent px-2 text-sm text-foreground outline-none placeholder:text-muted-foreground/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        data-test="pausa-nota"
                    />
                </label>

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

                <div class="flex items-end gap-2 border-t pt-3">
                    <label
                        class="grid flex-1 gap-1 text-xs text-muted-foreground"
                    >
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
                    <label
                        class="grid flex-1 gap-1 text-xs text-muted-foreground"
                    >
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
                </div>
                <p class="text-xs text-muted-foreground">
                    De 1 segundo a 60 minutos.
                </p>
            </form>
        </PopoverContent>
    </Popover>
</template>
