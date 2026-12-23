<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    FileJson,
    FolderMinus,
    FolderOpen,
    ListMusic,
    ListPlus,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import CarpetaController from '@/actions/App/Http/Controllers/CarpetaController';
import RespaldoController from '@/actions/App/Http/Controllers/RespaldoController';
import InputError from '@/components/InputError.vue';
import EtiquetaDeLugares from '@/components/lugares/EtiquetaDeLugares.vue';
import HabilitarEnLugares from '@/components/lugares/HabilitarEnLugares.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';
import { duracionLarga } from '@/lib/formato';
import { show as verPlaylist } from '@/routes/playlists';
import type { LugaresDeItem } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

/**
 * Una carpeta: «Retiro de enero» con sus sesiones. No se reproduce: es la
 * lista para entrar a cada playlist. Se habilita en los lugares la carpeta,
 * no cada playlist de adentro.
 */
const props = defineProps<{
    carpeta: {
        id: number;
        nombre: string;
        autor: string;
        mia: boolean;
        editable: boolean;
    };
    /** Sus playlists (no se llama `playlists`: ese es el de la barra lateral). */
    adentro: {
        id: number;
        nombre: string;
        temas: number;
        duracion: number;
        editable: boolean;
    }[];
    paraAgregar: { id: number; nombre: string }[];
    lugares: LugaresDeItem;
}>();

const recargar = ['carpeta', 'adentro', 'paraAgregar', 'lugares'];

/* ---------- Playlists ---------- */

const { abrirEnCarpeta } = useNuevaPlaylist();

const agregar = (id: number) =>
    router.post(
        CarpetaController.ponerPlaylist.url(props.carpeta.id),
        { playlist_id: id },
        {
            preserveScroll: true,
            preserveState: true,
            only: [...recargar, 'playlists', 'carpetas'],
        },
    );

const sacar = async (p: { id: number; nombre: string }) => {
    if (
        await confirmar({
            titulo: `¿Sacar «${p.nombre}» de la carpeta?`,
            mensaje:
                'No se borra: queda suelta, y la ven solo su dueño y el superadmin hasta que un admin la habilite.',
            accion: 'Sacar',
        })
    ) {
        router.delete(
            CarpetaController.sacarPlaylist.url({
                carpeta: props.carpeta.id,
                playlist: p.id,
            }),
            {
                preserveScroll: true,
                preserveState: true,
                only: [...recargar, 'playlists', 'carpetas'],
            },
        );
    }
};

/* ---------- Renombrar y borrar ---------- */

const renombrarAbierto = ref(false);
const nombre = ref('');
const errorNombre = ref('');

const abrirRenombrar = () => {
    nombre.value = props.carpeta.nombre;
    errorNombre.value = '';
    renombrarAbierto.value = true;
};

const renombrar = () => {
    router.patch(
        CarpetaController.update.url(props.carpeta.id),
        { nombre: nombre.value },
        {
            preserveScroll: true,
            onSuccess: () => (renombrarAbierto.value = false),
            onError: (e) => (errorNombre.value = e.nombre ?? ''),
        },
    );
};

const borrar = async () => {
    if (
        await confirmar({
            titulo: `¿Borrar la carpeta «${props.carpeta.nombre}»?`,
            mensaje:
                'Sus playlists no se borran: quedan sueltas, y las ven solo sus dueños y el superadmin hasta que un admin las habilite.',
            accion: 'Borrar',
            peligro: true,
        })
    ) {
        router.delete(CarpetaController.destroy.url(props.carpeta.id));
    }
};

const total = () => props.adentro.reduce((s, p) => s + p.duracion, 0);
</script>

<template>
    <Head :title="carpeta.nombre" />

    <div class="space-y-6 py-4 md:py-6" data-test="carpeta">
        <header class="space-y-2 px-4 md:px-6">
            <p
                class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                <FolderOpen class="size-3.5" />
                Carpeta
            </p>
            <h1 class="text-2xl font-bold wrap-break-word md:text-3xl">
                {{ carpeta.nombre }}
            </h1>
            <p class="text-sm text-muted-foreground">
                De {{ carpeta.autor }} · {{ adentro.length }}
                {{ adentro.length === 1 ? 'playlist' : 'playlists' }}
                <template v-if="adentro.length">
                    · {{ duracionLarga(total()) }}
                </template>
            </p>
            <EtiquetaDeLugares
                v-if="carpeta.mia || lugares.puedeHabilitar"
                :se-ve-en="lugares.seVeEn"
                que="carpeta"
            />

            <div class="flex flex-wrap items-center gap-2 pt-2">
                <HabilitarEnLugares
                    v-if="lugares.puedeHabilitar"
                    tipo="carpeta"
                    :id="carpeta.id"
                    :lugares="lugares"
                />
                <Button
                    size="sm"
                    variant="outline"
                    title="Un archivo con la carpeta y sus playlists, para guardarlo o cargarlo después"
                    as-child
                >
                    <a
                        :href="RespaldoController.carpeta.url(carpeta.id)"
                        data-test="exportar-carpeta"
                    >
                        <FileJson class="size-4" />
                        Exportar
                    </a>
                </Button>

                <template v-if="carpeta.editable">
                    <Button
                        size="sm"
                        data-test="nueva-playlist-adentro"
                        @click="
                            abrirEnCarpeta({
                                id: carpeta.id,
                                nombre: carpeta.nombre,
                            })
                        "
                    >
                        <Plus class="size-4" />
                        Nueva playlist adentro
                    </Button>
                    <DropdownMenu :modal="false">
                        <DropdownMenuTrigger as-child>
                            <Button
                                size="sm"
                                variant="outline"
                                data-test="agregar-a-carpeta"
                            >
                                <ListPlus class="size-4" />
                                Agregar una playlist…
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="start"
                            class="max-h-80 w-64 overflow-y-auto"
                        >
                            <DropdownMenuLabel
                                class="text-xs text-muted-foreground"
                            >
                                Pasa a esta carpeta
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="p in paraAgregar"
                                :key="p.id"
                                @select="agregar(p.id)"
                            >
                                <ListMusic class="size-4" />
                                <span class="truncate">{{ p.nombre }}</span>
                            </DropdownMenuItem>
                            <p
                                v-if="!paraAgregar.length"
                                class="px-2 py-1.5 text-sm text-muted-foreground"
                            >
                                No hay playlists sueltas para mover.
                            </p>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Button size="sm" variant="outline" @click="abrirRenombrar">
                        <Pencil class="size-4" />
                        Renombrar
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        data-test="borrar-carpeta"
                        @click="borrar"
                    >
                        <Trash2 class="size-4" />
                        Borrar carpeta
                    </Button>
                </template>
            </div>
        </header>

        <div
            v-if="!adentro.length"
            class="mx-4 rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground md:mx-6"
        >
            <template v-if="carpeta.editable">
                Todavía no tiene playlists. Creá una con «Nueva playlist
                adentro», pasá una con «Agregar una playlist…» o arrastrala
                desde la barra lateral hasta la carpeta.
            </template>
            <template v-else>Esta carpeta todavía no tiene playlists.</template>
        </div>

        <ol v-else class="divide-y divide-border/60 px-4 md:px-6">
            <li
                v-for="p in adentro"
                :key="p.id"
                class="flex items-center gap-3 py-2"
                :data-test="`en-carpeta-${p.id}`"
            >
                <ListMusic class="size-4 shrink-0 text-muted-foreground" />
                <Link
                    :href="verPlaylist(p.id)"
                    class="min-w-0 flex-1 truncate font-medium hover:underline"
                    >{{ p.nombre }}</Link
                >
                <span
                    class="shrink-0 text-sm text-muted-foreground tabular-nums"
                >
                    {{ p.temas }} {{ p.temas === 1 ? 'tema' : 'temas'
                    }}<span class="hidden sm:inline">
                        · {{ duracionLarga(p.duracion) }}</span
                    >
                </span>
                <Button
                    v-if="carpeta.editable && p.editable"
                    size="icon"
                    variant="ghost"
                    class="size-8 shrink-0 text-muted-foreground hover:text-destructive"
                    :aria-label="`Sacar ${p.nombre} de la carpeta`"
                    title="Sacar de la carpeta"
                    @click="sacar(p)"
                >
                    <FolderMinus class="size-4" />
                </Button>
            </li>
        </ol>
    </div>

    <Dialog v-model:open="renombrarAbierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="renombrar">
                <DialogHeader>
                    <DialogTitle>Renombrar carpeta</DialogTitle>
                </DialogHeader>
                <div class="space-y-2">
                    <Label for="carpeta-nombre">Nombre</Label>
                    <Input
                        id="carpeta-nombre"
                        v-model="nombre"
                        maxlength="100"
                        required
                    />
                    <InputError :message="errorNombre" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="renombrarAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="!nombre.trim()">
                        Guardar
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
