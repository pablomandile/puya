<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AudioLines,
    Check,
    Cloud,
    FileText,
    GripVertical,
    Loader2,
    Minus,
    Pause,
    Pencil,
    Play,
    Trash2,
    X,
} from '@lucide/vue';
import Sortable from 'sortablejs';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PlaylistController from '@/actions/App/Http/Controllers/PlaylistController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useReproductor } from '@/composables/useReproductor';
import { useScripts } from '@/composables/useScripts';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
import { duracion, duracionLarga } from '@/lib/formato';
import { pedirJson } from '@/lib/http';
import { interpretes } from '@/routes';
import { show as verAlbum } from '@/routes/albums';
import type {
    FilaCancion,
    FilaDePlaylist,
    PlaylistDetalle,
} from '@/types/catalogo';

const props = defineProps<{
    playlist: PlaylistDetalle;
    items: FilaDePlaylist[];
}>();

/** «Armar script»: un script nuevo con el nombre y el contenido de esta playlist. */
const page = usePage();
const esEditor = computed(() => page.props.auth.user?.esEditor ?? false);
const { armarDesdePlaylist } = useScripts();

/*
 * Una copia local de las filas: al arrastrar o quitar, la pantalla cambia
 * enseguida y el servidor se entera después. Cuando llegan filas frescas,
 * mandan ellas.
 */
const filas = ref<FilaDePlaylist[]>([...props.items]);

/**
 * Lo que este oyente desmarcó (por ítem: el mismo tema puede estar dos veces).
 * Es siempre el mismo Set, que se vacía y se vuelve a llenar: el reproductor
 * lo consulta en vivo, así desmarcar un tema mientras suena la lista lo
 * saltea cuando le toque.
 */
const desmarcados = reactive(new Set<number>());

const sincronizar = (items: FilaDePlaylist[]) => {
    filas.value = [...items];
    desmarcados.clear();
    items.filter((f) => !f.marcada).forEach((f) => desmarcados.add(f.item));
};

sincronizar(props.items);
watch(() => props.items, sincronizar);

const marcadas = computed(
    () => filas.value.filter((f) => !desmarcados.has(f.item)).length,
);
const estadoDeTodos = computed<boolean | 'indeterminate'>(() =>
    marcadas.value === filas.value.length
        ? true
        : marcadas.value === 0
          ? false
          : 'indeterminate',
);

/* ---------- El checkbox (de cada oyente) ---------- */

const marcar = async (f: FilaDePlaylist, marcada: boolean) => {
    const antes = !desmarcados.has(f.item);

    if (marcada) {
        desmarcados.delete(f.item);
    } else {
        desmarcados.add(f.item);
    }

    try {
        const { status } = await pedirJson(
            PlaylistController.marcar.url({
                playlist: props.playlist.id,
                item: f.item,
            }),
            { method: 'PUT', body: { marcada } },
        );

        if (status !== 200) {
            throw new Error(String(status));
        }
    } catch {
        if (antes) {
            desmarcados.delete(f.item);
        } else {
            desmarcados.add(f.item);
        }

        toast.error('No se pudo guardar. Probá de nuevo.');
    }
};

const marcarTodos = async (marcada: boolean) => {
    const antes = [...desmarcados];

    desmarcados.clear();

    if (!marcada) {
        filas.value.forEach((f) => desmarcados.add(f.item));
    }

    try {
        const { status } = await pedirJson(
            PlaylistController.marcarTodos.url(props.playlist.id),
            { method: 'PUT', body: { marcada } },
        );

        if (status !== 200) {
            throw new Error(String(status));
        }
    } catch {
        desmarcados.clear();
        antes.forEach((i) => desmarcados.add(i));
        toast.error('No se pudo guardar. Probá de nuevo.');
    }
};

/* ---------- Escuchar ---------- */

const { actual, sonando, reproducir, alternar, tocarFila, enLaNube } =
    useReproductor();
const { estados } = useTraerDeLaNube();

const saltear = (p: FilaCancion) =>
    p.item !== undefined && desmarcados.has(p.item);

const esLaActual = (f: FilaDePlaylist) => actual.value?.item === f.item;
const suenaEstaPlaylist = computed(
    () =>
        actual.value?.item !== undefined &&
        filas.value.some((f) => f.item === actual.value?.item),
);

const reproducirDesde = (i: number) => {
    if (esLaActual(filas.value[i])) {
        alternar();

        return;
    }

    reproducir(filas.value, i, { saltear });
};

const reproducirTodo = () =>
    suenaEstaPlaylist.value
        ? alternar()
        : reproducir(filas.value, 0, { saltear });

/* ---------- Editar (el dueño o un admin) ---------- */

const visitaQuieta = {
    preserveScroll: true,
    preserveState: true,
    only: ['items', 'playlist', 'playlists'],
};

const quitar = (f: FilaDePlaylist) => {
    filas.value = filas.value.filter((x) => x.item !== f.item);

    router.delete(
        PlaylistController.quitar.url({
            playlist: props.playlist.id,
            item: f.item,
        }),
        visitaQuieta,
    );
};

/** Arrastrar de la manija. Sortable mueve el DOM; se deshace y lo mueve Vue. */
const cuerpo = ref<HTMLElement | null>(null);
let sortable: Sortable | null = null;

watch(
    cuerpo,
    (el) => {
        sortable?.destroy();
        sortable = null;

        if (!el || !props.playlist.editable) {
            return;
        }

        sortable = Sortable.create(el, {
            handle: '[data-manija]',
            // Con eventos de mouse y táctiles, no el arrastre nativo: anda igual
            // en la compu y en el celular.
            forceFallback: true,
            animation: 150,
            ghostClass: 'opacity-40',
            onEnd: ({ item, from, oldIndex, newIndex }) => {
                if (
                    oldIndex === undefined ||
                    newIndex === undefined ||
                    oldIndex === newIndex
                ) {
                    return;
                }

                from.removeChild(item);
                from.insertBefore(item, from.children[oldIndex] ?? null);

                const nuevas = [...filas.value];
                const [movida] = nuevas.splice(oldIndex, 1);
                nuevas.splice(newIndex, 0, movida);
                filas.value = nuevas;

                router.put(
                    PlaylistController.ordenar.url(props.playlist.id),
                    { items: nuevas.map((f) => f.item) },
                    {
                        ...visitaQuieta,
                        onError: (e) => {
                            toast.error(
                                e.items ?? 'No se pudo guardar el orden.',
                            );
                            router.reload({ only: ['items'] });
                        },
                    },
                );
            },
        });
    },
    { flush: 'post' },
);

onBeforeUnmount(() => sortable?.destroy());

const editarAbierto = ref(false);
const datos = reactive({ nombre: '', descripcion: '' });
const errores = ref<Record<string, string>>({});

const abrirEditar = () => {
    datos.nombre = props.playlist.nombre;
    datos.descripcion = props.playlist.descripcion ?? '';
    errores.value = {};
    editarAbierto.value = true;
};

const guardar = () => {
    router.patch(PlaylistController.update.url(props.playlist.id), datos, {
        preserveScroll: true,
        onSuccess: () => (editarAbierto.value = false),
        onError: (e) => (errores.value = e),
    });
};

const borrar = () => {
    if (
        window.confirm(
            `¿Borrar la playlist «${props.playlist.nombre}»? Los temas siguen en la biblioteca.`,
        )
    ) {
        router.delete(PlaylistController.destroy.url(props.playlist.id));
    }
};

const verInterprete = (nombre: string) => interpretes({ query: { nombre } });
</script>

<template>
    <Head :title="playlist.nombre" />

    <div class="space-y-6 py-4 md:py-6">
        <header
            class="flex flex-col gap-6 px-4 sm:flex-row sm:items-end md:px-6"
        >
            <!-- Un mosaico con las carátulas de los primeros álbumes. -->
            <div
                class="grid size-40 shrink-0 self-center overflow-hidden rounded-md bg-muted shadow-sm sm:self-auto md:size-48"
                :class="playlist.portadas.length >= 4 ? 'grid-cols-2' : ''"
            >
                <template v-if="playlist.portadas.length >= 4">
                    <img
                        v-for="src in playlist.portadas"
                        :key="src"
                        :src="src"
                        alt=""
                        class="size-full object-cover"
                    />
                </template>
                <img
                    v-else-if="playlist.portadas.length"
                    :src="playlist.portadas[0]"
                    alt=""
                    class="size-full object-cover"
                />
                <AppLogoIcon v-else class="m-auto size-1/2 opacity-40" />
            </div>

            <div class="min-w-0 space-y-2">
                <p
                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Playlist
                </p>
                <h1 class="text-2xl font-bold wrap-break-word md:text-3xl">
                    {{ playlist.nombre }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    De {{ playlist.mia ? 'vos' : playlist.autor }} ·
                    {{ filas.length }}
                    {{ filas.length === 1 ? 'tema' : 'temas' }}
                    <template v-if="filas.length">
                        · {{ duracionLarga(playlist.duracionTotal) }}
                    </template>
                    <template v-if="marcadas < filas.length">
                        · escuchás {{ marcadas }}
                    </template>
                </p>
                <p
                    v-if="playlist.descripcion"
                    class="text-sm whitespace-pre-line"
                >
                    {{ playlist.descripcion }}
                </p>

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <Button
                        v-if="filas.length"
                        size="sm"
                        :disabled="!marcadas"
                        data-test="reproducir-playlist"
                        @click="reproducirTodo"
                    >
                        <Pause
                            v-if="suenaEstaPlaylist && sonando"
                            class="size-4 fill-current"
                        />
                        <Play v-else class="size-4 fill-current" />
                        {{
                            suenaEstaPlaylist && sonando
                                ? 'Pausa'
                                : 'Reproducir'
                        }}
                    </Button>
                    <template v-if="playlist.editable">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="abrirEditar"
                        >
                            <Pencil class="size-4" />
                            Editar
                        </Button>
                        <Button
                            v-if="esEditor && filas.length"
                            size="sm"
                            variant="outline"
                            title="Un script nuevo con esta playlist, para comentarla y exportarla a PDF"
                            data-test="armar-script"
                            @click="armarDesdePlaylist(playlist.id)"
                        >
                            <FileText class="size-4" />
                            Armar script
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-destructive hover:text-destructive"
                            @click="borrar"
                        >
                            <Trash2 class="size-4" />
                            Borrar playlist
                        </Button>
                    </template>
                </div>
            </div>
        </header>

        <div
            v-if="!filas.length"
            class="mx-4 rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground md:mx-6"
        >
            <template v-if="playlist.editable">
                Está vacía. Agregale temas con el botón «Agregar a playlist» de
                un álbum, o desde Canciones.
            </template>
            <template v-else>Esta playlist está vacía.</template>
        </div>

        <div v-else class="px-1 md:px-3">
            <table class="w-full table-fixed text-sm" data-test="playlist">
                <thead>
                    <tr
                        class="[&>th]:sticky [&>th]:top-16 [&>th]:z-10 [&>th]:border-b [&>th]:bg-background/95 [&>th]:py-2 [&>th]:text-left [&>th]:text-xs [&>th]:font-medium [&>th]:text-muted-foreground [&>th]:backdrop-blur"
                    >
                        <th scope="col" class="w-9 pl-3">
                            <Checkbox
                                :model-value="estadoDeTodos"
                                aria-label="Escuchar todos"
                                title="Marcar o desmarcar todos (sólo para vos)"
                                data-test="marcar-todos"
                                @update:model-value="
                                    marcarTodos(estadoDeTodos !== true)
                                "
                            >
                                <template #default="{ state }">
                                    <Minus
                                        v-if="state === 'indeterminate'"
                                        class="size-3.5"
                                    />
                                    <Check v-else class="size-3.5" />
                                </template>
                            </Checkbox>
                        </th>
                        <th v-if="playlist.editable" scope="col" class="w-6">
                            <span class="sr-only">Mover</span>
                        </th>
                        <th scope="col" class="w-9">
                            <span class="sr-only">Reproducir</span>
                        </th>
                        <th scope="col" class="px-3">Título</th>
                        <th
                            scope="col"
                            class="hidden w-[22%] px-3 md:table-cell"
                        >
                            Intérprete
                        </th>
                        <th
                            scope="col"
                            class="hidden w-[22%] px-3 lg:table-cell"
                        >
                            Álbum
                        </th>
                        <th scope="col" class="w-16 px-3 text-right">
                            Duración
                        </th>
                        <th v-if="playlist.editable" scope="col" class="w-10">
                            <span class="sr-only">Quitar</span>
                        </th>
                    </tr>
                </thead>
                <tbody ref="cuerpo">
                    <tr
                        v-for="(f, i) in filas"
                        :key="f.item"
                        class="group border-b border-border/50 select-none odd:bg-muted/30 hover:bg-muted/60"
                        :class="{
                            'bg-muted! font-medium': esLaActual(f),
                            'text-muted-foreground/60': desmarcados.has(f.item),
                        }"
                        :aria-current="esLaActual(f) ? 'true' : undefined"
                        :data-test="`item-${f.item}`"
                        @click="tocarFila($event, () => reproducirDesde(i))"
                        @dblclick="tocarFila($event, () => reproducirDesde(i))"
                    >
                        <td class="py-1.5 pl-3">
                            <Checkbox
                                :model-value="!desmarcados.has(f.item)"
                                :aria-label="`Escuchar ${f.titulo}`"
                                @update:model-value="
                                    (v) => marcar(f, v === true)
                                "
                            />
                        </td>
                        <td v-if="playlist.editable" class="py-1.5">
                            <span
                                data-manija
                                class="flex cursor-grab touch-none items-center justify-center text-muted-foreground/50 hover:text-foreground active:cursor-grabbing"
                                :aria-label="`Mover ${f.titulo}`"
                                title="Arrastrar para mover"
                            >
                                <GripVertical class="size-4" />
                            </span>
                        </td>
                        <td class="py-1 text-center">
                            <button
                                type="button"
                                class="inline-flex size-6 items-center justify-center rounded hover:bg-foreground/10"
                                :aria-label="
                                    esLaActual(f) && sonando
                                        ? `Pausar ${f.titulo}`
                                        : `Reproducir ${f.titulo}`
                                "
                                @click="reproducirDesde(i)"
                            >
                                <AudioLines
                                    v-if="esLaActual(f) && sonando"
                                    class="size-4 group-hover:hidden"
                                />
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground tabular-nums group-hover:hidden"
                                    >{{ i + 1 }}</span
                                >
                                <Pause
                                    v-if="esLaActual(f) && sonando"
                                    class="hidden size-3.5 fill-current group-hover:block"
                                />
                                <Play
                                    v-else
                                    class="hidden size-3.5 fill-current group-hover:block"
                                />
                            </button>
                        </td>
                        <td class="px-3 py-1.5">
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="truncate"
                                    :class="{
                                        'line-through decoration-1':
                                            desmarcados.has(f.item),
                                    }"
                                    :title="f.titulo"
                                    >{{ f.titulo }}</span
                                >
                                <Loader2
                                    v-if="estados[f.id] === 'trayendo'"
                                    class="size-3.5 shrink-0 animate-spin text-muted-foreground"
                                    aria-label="Trayendo de la nube"
                                />
                                <Cloud
                                    v-else-if="enLaNube(f)"
                                    class="size-3.5 shrink-0 text-muted-foreground/60"
                                    aria-label="Está en la nube: se trae al escucharla"
                                />
                            </div>
                            <p class="truncate text-xs opacity-70 md:hidden">
                                {{ f.interprete ?? '' }}
                            </p>
                        </td>
                        <td class="hidden truncate px-3 py-1.5 md:table-cell">
                            <Link
                                v-if="f.interprete"
                                :href="verInterprete(f.interprete)"
                                class="hover:underline"
                                :title="f.interprete"
                            >
                                {{ f.interprete }}
                            </Link>
                        </td>
                        <td class="hidden truncate px-3 py-1.5 lg:table-cell">
                            <Link
                                :href="verAlbum(f.album.id)"
                                class="hover:underline"
                                :title="f.album.titulo"
                            >
                                {{ f.album.titulo }}
                            </Link>
                        </td>
                        <td
                            class="px-3 py-1.5 text-right text-muted-foreground tabular-nums"
                        >
                            {{ duracion(f.duracion) }}
                        </td>
                        <td v-if="playlist.editable" class="py-1 text-center">
                            <Button
                                size="icon"
                                variant="ghost"
                                class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                :aria-label="`Quitar ${f.titulo} de la playlist`"
                                @click="quitar(f)"
                            >
                                <X class="size-4" />
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="px-3 pt-3 text-xs text-muted-foreground">
                Desmarcá un tema para no escucharlo: es sólo para vos, a los
                demás no les cambia nada.
                <template v-if="playlist.editable">
                    Arrastrá la manija para cambiar el orden.
                </template>
            </p>
        </div>
    </div>

    <Dialog v-model:open="editarAbierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="guardar">
                <DialogHeader>
                    <DialogTitle>Editar playlist</DialogTitle>
                </DialogHeader>
                <div class="space-y-2">
                    <Label for="pl-nombre">Nombre</Label>
                    <Input
                        id="pl-nombre"
                        v-model="datos.nombre"
                        maxlength="100"
                        required
                    />
                    <InputError :message="errores.nombre" />
                </div>
                <div class="space-y-2">
                    <Label for="pl-descripcion">Descripción</Label>
                    <textarea
                        id="pl-descripcion"
                        v-model="datos.descripcion"
                        rows="3"
                        maxlength="1000"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <InputError :message="errores.descripcion" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="editarAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="!datos.nombre.trim()">
                        Guardar
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
