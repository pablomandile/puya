<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Info, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AlbumController from '@/actions/App/Http/Controllers/AlbumController';
import PistaController from '@/actions/App/Http/Controllers/PistaController';
import Caratula from '@/components/Caratula.vue';
import EditarAlbum from '@/components/catalogo/EditarAlbum.vue';
import InformacionPista from '@/components/catalogo/InformacionPista.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { duracion, duracionLarga } from '@/lib/formato';
import { inicio } from '@/routes';
import type { AlbumDetalle, PistaDetalle } from '@/types/catalogo';

const props = defineProps<{
    album: AlbumDetalle;
    pistas: PistaDetalle[];
}>();

/*
 * Un solo argumento a propósito: Inertia 3 trata una función de layout de un
 * parámetro como «props del layout a partir de las de la página»; con dos la
 * tomaría como función de render.
 */
defineOptions({
    layout: (props: { album: AlbumDetalle }) => ({
        breadcrumbs: [
            { title: 'Biblioteca', href: inicio() },
            {
                title: props.album.titulo,
                href: AlbumController.show(props.album.id),
            },
        ],
    }),
});

const page = usePage();
const esAdmin = computed(() => page.props.auth.user?.esAdmin ?? false);

const variosDiscos = computed(
    () => new Set(props.pistas.map((p) => p.disco ?? 1)).size > 1,
);

const infoAbierta = ref(false);
const pistaElegida = ref<PistaDetalle | null>(null);
const verInformacion = (p: PistaDetalle) => {
    pistaElegida.value = p;
    infoAbierta.value = true;
};

const editarAbierto = ref(false);

const borrarAlbum = () => {
    if (
        window.confirm(
            `¿Borrar «${props.album.titulo}» con sus ${props.pistas.length} pistas? Se borran también los archivos y no hay vuelta atrás.`,
        )
    ) {
        router.delete(AlbumController.destroy.url(props.album.id));
    }
};

const borrarPista = (p: PistaDetalle) => {
    if (window.confirm(`¿Borrar «${p.titulo}»? Se borra también el archivo.`)) {
        router.delete(PistaController.destroy.url(p.id), {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <Head :title="album.titulo" />

    <div class="space-y-8 p-4 md:p-6">
        <header class="flex flex-col gap-6 sm:flex-row sm:items-end">
            <div class="w-48 shrink-0 self-center sm:self-auto md:w-56">
                <Caratula :src="album.portada" :alt="album.titulo" />
            </div>

            <div class="min-w-0 space-y-2">
                <p
                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Álbum
                </p>
                <h1 class="text-2xl font-bold wrap-break-word md:text-3xl">
                    {{ album.titulo }}
                </h1>
                <p class="text-lg">
                    {{ album.interprete ?? 'Intérprete desconocido' }}
                </p>
                <p class="text-sm text-muted-foreground">
                    <template v-if="album.genero"
                        >{{ album.genero }} ·
                    </template>
                    <template v-if="album.anio">{{ album.anio }} · </template>
                    {{ pistas.length }}
                    {{ pistas.length === 1 ? 'canción' : 'canciones' }} ·
                    {{ duracionLarga(album.duracionTotal) }}
                </p>

                <div
                    v-if="esAdmin"
                    class="flex flex-wrap items-center gap-2 pt-2"
                >
                    <Badge v-if="album.revisar" variant="outline">
                        Le faltaban tags: revisalo
                    </Badge>
                    <Button
                        size="sm"
                        variant="outline"
                        @click="editarAbierto = true"
                    >
                        <Pencil class="size-4" />
                        Editar
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        @click="borrarAlbum"
                    >
                        <Trash2 class="size-4" />
                        Borrar álbum
                    </Button>
                </div>
            </div>
        </header>

        <ol class="divide-y rounded-md border" data-test="pistas">
            <li
                v-for="p in pistas"
                :key="p.id"
                class="group flex items-center gap-3 px-3 py-2 text-sm hover:bg-muted/50"
            >
                <span
                    class="w-8 shrink-0 text-right text-muted-foreground tabular-nums"
                >
                    <template v-if="variosDiscos">{{ p.disco ?? 1 }}-</template
                    >{{ p.numero ?? '·' }}
                </span>

                <div class="min-w-0 flex-1">
                    <p class="truncate">{{ p.titulo }}</p>
                    <p
                        v-if="p.interprete && p.interprete !== album.interprete"
                        class="truncate text-xs text-muted-foreground"
                    >
                        {{ p.interprete }}
                    </p>
                </div>

                <span class="shrink-0 text-muted-foreground tabular-nums">
                    {{ duracion(p.duracion) }}
                </span>

                <div class="flex shrink-0 items-center">
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-8"
                        :aria-label="`Información de ${p.titulo}`"
                        @click="verInformacion(p)"
                    >
                        <Info class="size-4" />
                    </Button>
                    <Button
                        v-if="esAdmin"
                        size="icon"
                        variant="ghost"
                        class="size-8 text-muted-foreground hover:text-destructive"
                        :aria-label="`Borrar ${p.titulo}`"
                        @click="borrarPista(p)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </li>
        </ol>
    </div>

    <InformacionPista
        v-model:abierto="infoAbierta"
        :pista="pistas.find((p) => p.id === pistaElegida?.id) ?? null"
        :album="album"
        :es-admin="esAdmin"
    />

    <EditarAlbum
        v-if="esAdmin"
        v-model:abierto="editarAbierto"
        :album="album"
    />
</template>
