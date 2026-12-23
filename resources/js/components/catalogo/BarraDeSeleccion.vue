<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed } from 'vue';
import AgregarAPlaylist from '@/components/playlists/AgregarAPlaylist.vue';
import { Button } from '@/components/ui/button';

/**
 * La barra del modo selección del celular: cuántas hay elegidas, «Todas» y
 * «Agregar a playlist», que pregunta antes con el mismo modal que el arrastre.
 *
 * Va abajo, encima de la barra del reproductor (la música sigue sonando). Deja
 * en la página un espacio de su altura, para que no tape las últimas filas.
 */
const props = defineProps<{
    /** Las elegidas, en el orden de la lista. */
    filas: { id: number; titulo: string; pausa?: boolean }[];
    total: number;
    /**
     * Las filas son de una playlist (los ids son de sus ítems): se copian tal
     * cual, con sus pausas y partes.
     */
    deUnaPlaylist?: boolean;
}>();

const emit = defineEmits<{ salir: []; todas: [] }>();

const pistas = computed(() => props.filas.map((f) => f.id));
const titulos = computed(() => props.filas.map((f) => f.titulo));
const cantidad = computed(() => props.filas.length);
const pausas = computed(() => props.filas.filter((f) => f.pausa).length);
</script>

<template>
    <div
        class="h-[calc(4.25rem+env(safe-area-inset-bottom))]"
        aria-hidden="true"
    />

    <Teleport to="body">
        <Transition
            appear
            enter-from-class="translate-y-full"
            enter-active-class="transition-transform duration-200 ease-out"
        >
            <div
                class="fixed inset-x-0 bottom-0 z-40 border-t bg-background pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_12px_rgb(0_0_0/0.08)]"
                role="toolbar"
                aria-label="Canciones elegidas"
                data-test="barra-seleccion"
            >
                <div class="flex h-[4.25rem] items-center gap-1 pr-3 pl-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-11 shrink-0"
                        aria-label="Salir de la selección"
                        data-test="salir-seleccion"
                        @click="emit('salir')"
                    >
                        <X class="size-5" />
                    </Button>
                    <p
                        class="min-w-0 flex-1 truncate text-sm font-medium tabular-nums"
                        aria-live="polite"
                        data-test="cantidad-elegidas"
                    >
                        {{ cantidad }}
                        {{ cantidad === 1 ? 'elegida' : 'elegidas' }}
                    </p>
                    <Button
                        v-if="cantidad < total"
                        size="sm"
                        variant="ghost"
                        class="shrink-0"
                        data-test="elegir-todas"
                        @click="emit('todas')"
                    >
                        Todas
                    </Button>
                    <AgregarAPlaylist
                        :pistas="deUnaPlaylist ? [] : pistas"
                        :items="deUnaPlaylist ? pistas : undefined"
                        :pausas="pausas"
                        :titulos="titulos"
                        :que="
                            cantidad === 1
                                ? titulos[0]
                                : `${cantidad} ${deUnaPlaylist ? 'elementos' : 'temas'}`
                        "
                        :al-terminar="() => emit('salir')"
                        con-texto
                    />
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
