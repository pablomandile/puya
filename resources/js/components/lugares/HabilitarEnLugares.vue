<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import HabilitarController from '@/actions/App/Http/Controllers/Admin/HabilitarController';
import ElegirLugares from '@/components/lugares/ElegirLugares.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { LugaresDeItem } from '@/types/lugares';

/**
 * El botón «Lugares» (sólo admins) de un álbum, una playlist, una carpeta o un
 * script: en qué lugares se ve.
 */
const props = defineProps<{
    tipo: 'album' | 'playlist' | 'carpeta' | 'script';
    id: number;
    lugares: LugaresDeItem;
}>();

const abierto = ref(false);
const elegidos = ref<number[]>([]);
const guardando = ref(false);

watch(abierto, (si) => {
    if (si) {
        elegidos.value = [...props.lugares.elegidos];
    }
});

const conTemas = computed(() => props.tipo !== 'album');

const guardar = () => {
    const url = {
        album: () => HabilitarController.album.url(props.id),
        playlist: () => HabilitarController.playlist.url(props.id),
        carpeta: () => HabilitarController.carpeta.url(props.id),
        script: () => HabilitarController.script.url(props.id),
    }[props.tipo]();

    guardando.value = true;
    router.put(
        url,
        { lugares: elegidos.value },
        {
            preserveScroll: true,
            onSuccess: () => (abierto.value = false),
            onFinish: () => (guardando.value = false),
        },
    );
};

const completar = () => {
    const url = {
        album: () => '',
        playlist: () => HabilitarController.completarPlaylist.url(props.id),
        carpeta: () => HabilitarController.completarCarpeta.url(props.id),
        script: () => HabilitarController.completarScript.url(props.id),
    }[props.tipo]();

    router.post(url, {}, { preserveScroll: true });
};
</script>

<template>
    <Button
        variant="outline"
        size="sm"
        :class="lugares.faltantes > 0 && 'border-amber-500/60'"
        data-test="boton-lugares"
        @click="abierto = true"
    >
        <MapPin class="size-4" />
        Lugares
        <span
            v-if="lugares.elegidos.length"
            class="text-xs text-muted-foreground"
            >({{ lugares.elegidos.length }})</span
        >
    </Button>

    <Dialog v-model:open="abierto">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>¿Dónde se ve?</DialogTitle>
                <DialogDescription>
                    Lo ven las personas de los lugares tildados.
                    <template v-if="tipo === 'carpeta'">
                        Con la carpeta se ven todas sus playlists, y los álbumes
                        de sus temas se habilitan en los lugares que sumes.
                    </template>
                    <template v-else-if="conTemas">
                        Los álbumes de sus temas también se habilitan en los
                        lugares que sumes.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="!lugares.todos.length"
                class="text-sm text-muted-foreground"
            >
                Todavía no hay lugares. Crealos en Admin → Lugares.
            </p>
            <div v-else class="max-h-[50vh] overflow-y-auto">
                <ElegirLugares v-model="elegidos" :lugares="lugares.todos" />
            </div>

            <div
                v-if="conTemas && lugares.faltantes > 0"
                class="space-y-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
                data-test="aviso-faltantes"
            >
                <p>
                    Hay temas de álbumes que no están habilitados en alguno de
                    sus lugares: ahí no suenan.
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    data-test="completar-albumes"
                    @click="completar"
                >
                    Habilitar también esos álbumes
                </Button>
            </div>

            <DialogFooter>
                <Button variant="ghost" @click="abierto = false"
                    >Cancelar</Button
                >
                <Button
                    :disabled="guardando"
                    data-test="guardar-lugares"
                    @click="guardar"
                    >Guardar</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
