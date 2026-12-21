<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirmar } from '@/composables/useConfirmar';
import type { OpcionesDeConfirmar } from '@/composables/useConfirmar';

/**
 * El modal de `confirmar()`: uno solo para toda la app, en el layout.
 * Cerrarlo (Escape, la cruz, tocar afuera) es lo mismo que Cancelar, y el
 * foco arranca en Cancelar: un Enter de más no borra nada.
 */
const { pedido } = useConfirmar();

// Lo que se muestra: queda el último mientras el modal se cierra con la animación.
const texto = ref<OpcionesDeConfirmar>({ titulo: '' });

watch(pedido, (p) => {
    if (p) {
        texto.value = p;
    }
});

const responder = (ok: boolean) => pedido.value?.responder(ok);

const abierto = computed({
    get: () => pedido.value !== null,
    set: (a) => {
        if (!a) {
            responder(false);
        }
    },
});
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="sm:max-w-md" data-test="confirmar-modal">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">
                    {{ texto.titulo }}
                </DialogTitle>
                <DialogDescription v-if="texto.mensaje">
                    {{ texto.mensaje }}
                </DialogDescription>
            </DialogHeader>

            <DialogFooter>
                <Button
                    type="button"
                    variant="ghost"
                    data-test="confirmar-cancelar"
                    @click="responder(false)"
                >
                    Cancelar
                </Button>
                <Button
                    type="button"
                    :variant="texto.peligro ? 'destructive' : 'default'"
                    data-test="confirmar-aceptar"
                    @click="responder(true)"
                >
                    {{ texto.accion ?? 'Aceptar' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
