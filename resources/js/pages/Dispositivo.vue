<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useOnline } from '@vueuse/core';
import { AudioLines, Loader2, Pause, Play, Trash2, WifiOff } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import Caratula from '@/components/Caratula.vue';
import { Button } from '@/components/ui/button';
import { useOffline } from '@/composables/useOffline';
import type { FichaGuardada } from '@/composables/useOffline';
import { useReproductor } from '@/composables/useReproductor';
import { duracion, tamanio } from '@/lib/formato';
import { show as verAlbum } from '@/routes/albums';
import { confirmar } from '@/composables/useConfirmar';

/**
 * Lo guardado en este dispositivo (sólo admins). No le pide nada al servidor:
 * lo lee todo de la caché del navegador, por eso abre sin conexión.
 */
const { listar, borrar, espacio } = useOffline();
const {
    cancion: actual,
    sonando,
    reproducir,
    alternar,
    tocarFila,
} = useReproductor();
const enLinea = useOnline();

const fichas = ref<FichaGuardada[]>([]);
const cargando = ref(true);
const lugar = ref<{ usado: number; total: number } | null>(null);

const cargar = async () => {
    fichas.value = await listar();
    lugar.value = await espacio();
    cargando.value = false;
};

onMounted(cargar);

/** Agrupado por álbum, cada uno con sus pistas en orden. */
const albums = computed(() => {
    const porAlbum = new Map<number, FichaGuardada[]>();

    for (const f of fichas.value) {
        porAlbum.set(f.album.id, [...(porAlbum.get(f.album.id) ?? []), f]);
    }

    return [...porAlbum.values()]
        .map((pistas) => ({
            ...pistas[0].album,
            pistas: pistas.sort(
                (a, b) =>
                    (a.disco ?? 1) - (b.disco ?? 1) ||
                    (a.numero ?? 0) - (b.numero ?? 0),
            ),
            bytes: pistas.reduce((t, p) => t + p.bytes, 0),
        }))
        .sort((a, b) => a.titulo.localeCompare(b.titulo, 'es'));
});

const totalGuardado = computed(() =>
    fichas.value.reduce((t, f) => t + f.bytes, 0),
);

type AlbumGuardado = (typeof albums.value)[number];

const suena = (a: AlbumGuardado) => actual.value?.album.id === a.id;
const esLaActual = (f: FichaGuardada) => actual.value?.id === f.id;

const reproducirAlbum = (a: AlbumGuardado, desde = 0) => {
    if (desde === 0 && suena(a)) {
        alternar();

        return;
    }

    if (esLaActual(a.pistas[desde])) {
        alternar();

        return;
    }

    reproducir(a.pistas, desde);
};

const quitarAlbum = async (a: AlbumGuardado) => {
    if (
        !(await confirmar({
            titulo: `¿Quitar «${a.titulo}» de este dispositivo?`,
            mensaje:
                'Sigue en la biblioteca; sólo deja de estar disponible sin conexión.',
            accion: 'Quitar',
            peligro: true,
        }))
    ) {
        return;
    }

    await Promise.all(a.pistas.map((p) => borrar(p.id)));
    await cargar();
};

const quitarPista = async (f: FichaGuardada) => {
    await borrar(f.id);
    await cargar();
};
</script>

<template>
    <Head title="En este dispositivo" />

    <div class="space-y-6 p-4 md:p-6">
        <div class="space-y-1">
            <h1 class="text-xl font-semibold">En este dispositivo</h1>
            <p class="text-sm text-muted-foreground">
                Lo que guardaste para escuchar sin conexión. Es sólo de este
                dispositivo: en otro, se guarda aparte.
            </p>
            <p
                v-if="fichas.length || lugar"
                class="text-sm text-muted-foreground"
                data-test="espacio"
            >
                <template v-if="fichas.length">
                    {{ fichas.length }}
                    {{ fichas.length === 1 ? 'tema' : 'temas' }} ·
                    {{ tamanio(totalGuardado) }}
                </template>
                <template v-if="lugar && lugar.total">
                    <template v-if="fichas.length"> · </template>
                    quedan {{ tamanio(lugar.total - lugar.usado) }} libres
                </template>
            </p>
        </div>

        <p
            v-if="!enLinea"
            class="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
        >
            <WifiOff class="size-4 shrink-0" />
            Sin conexión: acá está lo que podés escuchar.
        </p>

        <div
            v-if="cargando"
            class="flex items-center gap-2 text-sm text-muted-foreground"
        >
            <Loader2 class="size-4 animate-spin" />
            Mirando qué hay guardado…
        </div>

        <div
            v-else-if="!fichas.length"
            class="rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Todavía no guardaste nada en este dispositivo. En la página de un
            álbum, «Guardar en el dispositivo».
        </div>

        <section
            v-for="a in albums"
            :key="a.id"
            class="flex flex-col gap-4 sm:flex-row"
            :data-test="`guardado-${a.id}`"
        >
            <div class="w-32 shrink-0 self-start">
                <Caratula :src="a.portada" :alt="a.titulo" />
            </div>

            <div class="min-w-0 flex-1 space-y-3">
                <div>
                    <component
                        :is="enLinea ? Link : 'span'"
                        :href="enLinea ? verAlbum(a.id).url : undefined"
                        class="block truncate text-lg font-semibold hover:underline"
                    >
                        {{ a.titulo }}
                    </component>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ a.interprete ?? 'Intérprete desconocido' }} ·
                        {{ a.pistas.length }}
                        {{ a.pistas.length === 1 ? 'tema' : 'temas' }} ·
                        {{ tamanio(a.bytes) }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Button size="sm" @click="reproducirAlbum(a)">
                        <Pause
                            v-if="suena(a) && sonando"
                            class="size-4 fill-current"
                        />
                        <Play v-else class="size-4 fill-current" />
                        {{ suena(a) && sonando ? 'Pausa' : 'Reproducir' }}
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        @click="quitarAlbum(a)"
                    >
                        <Trash2 class="size-4" />
                        Quitar del dispositivo
                    </Button>
                </div>

                <ol class="divide-y rounded-md border">
                    <li
                        v-for="(f, i) in a.pistas"
                        :key="f.id"
                        class="group flex items-center gap-3 px-3 py-1.5 text-sm select-none hover:bg-muted/50"
                        :class="{ 'bg-muted/60 font-medium': esLaActual(f) }"
                        @click="tocarFila($event, () => reproducirAlbum(a, i))"
                        @dblclick="
                            tocarFila($event, () => reproducirAlbum(a, i))
                        "
                    >
                        <button
                            type="button"
                            class="flex h-6 w-7 shrink-0 items-center justify-end rounded text-muted-foreground tabular-nums"
                            :aria-label="`Reproducir ${f.titulo}`"
                            @click="reproducirAlbum(a, i)"
                        >
                            <AudioLines
                                v-if="esLaActual(f) && sonando"
                                class="size-4 text-foreground"
                            />
                            <template v-else>{{ f.numero ?? '·' }}</template>
                        </button>
                        <span class="min-w-0 flex-1 truncate">{{
                            f.titulo
                        }}</span>
                        <span
                            class="hidden shrink-0 text-xs text-muted-foreground sm:inline"
                            >{{ tamanio(f.bytes) }}</span
                        >
                        <span
                            class="shrink-0 text-muted-foreground tabular-nums"
                            >{{ duracion(f.duracion) }}</span
                        >
                        <Button
                            size="icon"
                            variant="ghost"
                            class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                            :aria-label="`Quitar ${f.titulo} del dispositivo`"
                            @click="quitarPista(f)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </li>
                </ol>
            </div>
        </section>
    </div>
</template>
