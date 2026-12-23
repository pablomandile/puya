<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Disc3, Loader2, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PlaylistController from '@/actions/App/Http/Controllers/PlaylistController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { pedirJson } from '@/lib/http';

/**
 * «¿Agregar a «Para el viaje»?»: la confirmación al soltar canciones o un
 * álbum sobre una playlist. Uno solo para toda la app, en el layout.
 *
 * Al abrirse le pregunta al servidor cuántos temas son y cuáles ya están en
 * la playlist, para avisarlo (se pueden agregar igual: se permiten repetidos).
 */
const { pendiente } = useArrastrarAPlaylist();

type Revision = {
    temas: number;
    yaEstan: number;
    repetidos: string[];
    album: { titulo: string; portada: string | null } | null;
};

const revision = ref<Revision | null>(null);
const revisando = ref(false);
const enviando = ref(false);

const abierto = computed({
    get: () => pendiente.value !== null,
    set: (a) => {
        if (!a) {
            pendiente.value = null;
        }
    },
});

/** Lo que va al servidor, igual para revisar y para agregar. */
const cuerpo = computed(() => {
    const c = pendiente.value?.carga;

    if (!c) {
        return {};
    }

    if ('album' in c) {
        return { album: c.album };
    }

    return 'items' in c ? { items: c.items } : { pistas: c.pistas };
});

watch(pendiente, async (p) => {
    revision.value = null;

    if (!p) {
        return;
    }

    revisando.value = true;

    try {
        const { status, datos } = await pedirJson<Revision>(
            PlaylistController.revisar.url(p.playlist.id),
            { body: cuerpo.value },
        );

        // Mientras revisaba, cerraron o soltaron otra cosa.
        if (pendiente.value !== p) {
            return;
        }

        if (status === 200) {
            revision.value = datos;
        }
    } catch {
        // Sin la revisión se puede agregar igual: sólo falta el aviso.
    } finally {
        if (pendiente.value === p) {
            revisando.value = false;
        }
    }
});

const titulos = computed(() => {
    const c = pendiente.value?.carga;

    return c && !('album' in c) ? c.titulos : [];
});

const cantidad = computed(() => revision.value?.temas ?? titulos.value.length);

/** «5 temas», o con filas de una playlist, «4 temas y 1 pausa». */
const resumen = computed(() => {
    const c = pendiente.value?.carga;
    const pausas = c && 'items' in c ? c.pausas : 0;
    const temas = titulos.value.length - pausas;
    const partes = [];

    if (temas > 0) {
        partes.push(`${temas} ${temas === 1 ? 'tema' : 'temas'}`);
    }

    if (pausas > 0) {
        partes.push(`${pausas} ${pausas === 1 ? 'pausa' : 'pausas'}`);
    }

    return partes.join(' y ');
});

/*
 * Enter confirma. Al abrirse, el foco va al formulario (y no a Cancelar, que
 * es el primer botón): así Enter agrega y Escape cierra.
 */
const formulario = ref<HTMLFormElement | null>(null);

const alAbrir = (e: Event) => {
    e.preventDefault();
    formulario.value?.focus();
};

const alApretarEnter = (e: KeyboardEvent) => {
    if (!(e.target as HTMLElement).closest('button')) {
        e.preventDefault();
        agregar();
    }
};

const agregar = () => {
    const p = pendiente.value;

    if (!p || enviando.value || revisando.value) {
        return;
    }

    enviando.value = true;

    router.post(PlaylistController.agregar.url(p.playlist.id), cuerpo.value, {
        preserveScroll: true,
        preserveState: true,
        only: ['playlists', 'playlist', 'items', 'bloques', 'historial'],
        onSuccess: () => {
            pendiente.value = null;
            p.alTerminar?.();
        },
        onFinish: () => (enviando.value = false),
    });
};
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent
            class="sm:max-w-md"
            data-test="confirmar-agregar"
            @open-auto-focus="alAbrir"
        >
            <form
                v-if="pendiente"
                ref="formulario"
                tabindex="-1"
                class="space-y-4 outline-none"
                @submit.prevent="agregar"
                @keydown.enter="alApretarEnter"
            >
                <DialogHeader>
                    <DialogTitle class="wrap-anywhere">
                        ¿Agregar a «{{ pendiente.playlist.nombre }}»?
                    </DialogTitle>
                    <DialogDescription>
                        Se suman al final de la playlist.
                    </DialogDescription>
                </DialogHeader>

                <!-- Un álbum: su carátula, su título y cuántos temas. -->
                <div
                    v-if="'album' in pendiente.carga"
                    class="flex items-center gap-3"
                >
                    <div
                        class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded bg-muted"
                    >
                        <img
                            v-if="revision?.album?.portada"
                            :src="revision.album.portada"
                            alt=""
                            class="size-full object-cover"
                        />
                        <Disc3 v-else class="size-6 text-muted-foreground" />
                    </div>
                    <div class="min-w-0 text-sm">
                        <p class="font-medium wrap-anywhere">
                            El álbum «{{ pendiente.carga.titulo }}»
                        </p>
                        <p class="text-muted-foreground" data-test="cantidad">
                            <template v-if="revision"
                                >{{ cantidad }}
                                {{
                                    cantidad === 1 ? 'tema' : 'temas'
                                }}</template
                            >
                            <template v-else>…</template>
                        </p>
                    </div>
                </div>

                <!-- Uno o varios temas. -->
                <div v-else class="text-sm">
                    <p v-if="titulos.length === 1" class="font-medium">
                        «{{ titulos[0] }}»
                    </p>
                    <template v-else>
                        <p class="font-medium" data-test="cantidad">
                            {{ resumen }}
                        </p>
                        <ul
                            class="mt-1 max-h-32 list-inside list-disc overflow-y-auto text-muted-foreground"
                        >
                            <li
                                v-for="(t, i) in titulos"
                                :key="i"
                                class="truncate"
                            >
                                {{ t }}
                            </li>
                        </ul>
                    </template>
                </div>

                <!-- Los que ya están: se agregan igual, pero que se sepa. -->
                <div
                    v-if="revision && revision.yaEstan > 0"
                    class="flex gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200"
                    data-test="aviso-repetidos"
                >
                    <TriangleAlert class="mt-0.5 size-4 shrink-0" />
                    <p>
                        <template v-if="revision.yaEstan === cantidad">
                            {{
                                cantidad === 1
                                    ? 'Este tema ya está'
                                    : 'Todos estos temas ya están'
                            }}
                            en la playlist.
                        </template>
                        <template v-else>
                            {{ revision.yaEstan }} de estos temas ya
                            {{ revision.yaEstan === 1 ? 'está' : 'están' }} en
                            la playlist: {{ revision.repetidos.join(', ')
                            }}{{
                                revision.yaEstan > revision.repetidos.length
                                    ? '…'
                                    : ''
                            }}.
                        </template>
                        Se van a agregar igual.
                    </p>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="pendiente = null"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        :disabled="revisando || enviando"
                        data-test="confirmar"
                    >
                        <Loader2
                            v-if="revisando || enviando"
                            class="size-4 animate-spin"
                        />
                        Agregar
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
