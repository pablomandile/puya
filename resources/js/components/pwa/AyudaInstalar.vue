<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { usePwaInstall } from '@/composables/usePwaInstall';

/**
 * Cómo instalarla a mano: en iPhone (Safari no tiene botón de instalar) o
 * cuando el navegador ya usó su única oferta. Uno solo, en el layout.
 */
const { ayudaAbierta, esIos } = usePwaInstall();
</script>

<template>
    <Dialog v-model:open="ayudaAbierta">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Instalar Puya</DialogTitle>
                <DialogDescription>
                    Queda como una app más, con su ícono.
                </DialogDescription>
            </DialogHeader>

            <ol class="list-decimal space-y-2 pl-5 text-sm">
                <template v-if="esIos">
                    <li>
                        Tocá <strong>Compartir</strong> (el cuadrado con la
                        flecha) en la barra de Safari.
                    </li>
                    <li>Elegí <strong>Agregar a inicio</strong>.</li>
                    <li>Confirmá con <strong>Agregar</strong>.</li>
                </template>
                <template v-else>
                    <li>Abrí el menú del navegador (los tres puntos).</li>
                    <li>
                        Elegí <strong>Instalar app</strong> o
                        <strong>Agregar a la pantalla principal</strong>.
                    </li>
                </template>
            </ol>

            <DialogFooter>
                <Button @click="ayudaAbierta = false">Entendido</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
