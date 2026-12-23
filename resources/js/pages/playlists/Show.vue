<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AudioLines,
    Boxes,
    Check,
    ChevronRight,
    Cloud,
    Copy,
    FileJson,
    FileText,
    Folder,
    FolderInput,
    FolderMinus,
    GripVertical,
    Hourglass,
    ListMusic,
    Loader2,
    Minus,
    Pause,
    Pencil,
    Play,
    Plus,
    Redo2,
    Scissors,
    Trash2,
    Undo2,
    Ungroup,
    X,
} from '@lucide/vue';
import {
    useElementSize,
    useEventListener,
    useLocalStorage,
    useMediaQuery,
} from '@vueuse/core';
import Sortable from 'sortablejs';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CarpetaController from '@/actions/App/Http/Controllers/CarpetaController';
import PlaylistController from '@/actions/App/Http/Controllers/PlaylistController';
import RespaldoController from '@/actions/App/Http/Controllers/RespaldoController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import InputError from '@/components/InputError.vue';
import EtiquetaDeLugares from '@/components/lugares/EtiquetaDeLugares.vue';
import HabilitarEnLugares from '@/components/lugares/HabilitarEnLugares.vue';
import EditorDePausa from '@/components/playlists/EditorDePausa.vue';
import EditorDeTramo from '@/components/playlists/EditorDeTramo.vue';
import { Button } from '@/components/ui/button';
import BarraDeSeleccion from '@/components/catalogo/BarraDeSeleccion.vue';
import { Checkbox } from '@/components/ui/checkbox';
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
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { useReproductor } from '@/composables/useReproductor';
import { useScripts } from '@/composables/useScripts';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
import { armarEntradas, ordenNuevo } from '@/lib/bloques';
import type { Entrada } from '@/lib/bloques';
import { duracion, duracionLarga } from '@/lib/formato';
import { pedirJson } from '@/lib/http';
import { useSeleccion } from '@/composables/useSeleccion';
import { temasYPausas } from '@/lib/respaldo';
import { textoDePausa } from '@/lib/pausa';
import { interpretes } from '@/routes';
import { show as verAlbum } from '@/routes/albums';
import { show as verCarpeta } from '@/routes/carpetas';
import type {
    BloqueDePlaylist,
    EnLaCola,
    FilaDePausa,
    FilaDePlaylist,
    PlaylistDetalle,
    TemaDePlaylist,
} from '@/types/catalogo';
import type { LugaresDeItem } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

/** Un cambio del historial: lo que deshace (o rehace) el botón. */
type CambioDeHistorial = {
    id: number;
    descripcion: string;
    autor: string | null;
    cuando: string | null;
};

const props = defineProps<{
    playlist: PlaylistDetalle;
    items: FilaDePlaylist[];
    /** Los bloques de los grupos insertados (cada ítem dice en cuál está). */
    bloques: BloqueDePlaylist[];
    lugares: LugaresDeItem;
    /** Deshacer y rehacer: null si quien mira no la edita. */
    historial: {
        deshacer: CambioDeHistorial | null;
        rehacer: CambioDeHistorial | null;
    } | null;
}>();

/*
 * Deshacer y rehacer: cada cambio (agregar, quitar, mover, dividir, una
 * pausa, el nombre…) queda en el historial de la playlist, que es uno solo
 * para todos los que la editan. Con los botones o con Ctrl+Z / Ctrl+Shift+Z
 * (o Ctrl+Y). Se manda el id del cambio: si alguien la tocó en el medio, el
 * servidor no deshace algo que no es lo que se ve en el botón.
 */
const moviendoHistorial = ref(false);

const hace = (iso: string | null) => {
    if (!iso) {
        return '';
    }

    const minutos = Math.round((Date.now() - new Date(iso).getTime()) / 60000);

    if (minutos < 1) {
        return 'recién';
    }

    if (minutos < 60) {
        return `hace ${minutos} min`;
    }

    const horas = Math.round(minutos / 60);

    if (horas < 24) {
        return horas === 1 ? 'hace una hora' : `hace ${horas} horas`;
    }

    return new Date(iso).toLocaleDateString('es-AR', {
        day: 'numeric',
        month: 'short',
    });
};

const tituloDeHistorial = (que: string, c: CambioDeHistorial | null) =>
    c
        ? `${que}: ${c.descripcion} (${[c.autor, hace(c.cuando)].filter(Boolean).join(', ')})`
        : `No hay nada para ${que.toLowerCase()}`;

const moverHistorial = (hacia: 'deshacer' | 'rehacer') => {
    const cambio = props.historial?.[hacia];

    if (!cambio || moviendoHistorial.value) {
        return;
    }

    router.post(
        hacia === 'deshacer'
            ? PlaylistController.deshacer.url(props.playlist.id)
            : PlaylistController.rehacer.url(props.playlist.id),
        { cambio: cambio.id },
        {
            preserveScroll: true,
            onStart: () => (moviendoHistorial.value = true),
            onFinish: () => (moviendoHistorial.value = false),
            onError: (e) => toast.error(e.cambio ?? 'No se pudo.'),
        },
    );
};

useEventListener(document, 'keydown', (e: KeyboardEvent) => {
    if (!props.historial || !(e.ctrlKey || e.metaKey) || e.altKey) {
        return;
    }

    const tecla = e.key.toLowerCase();
    const hacia =
        tecla === 'z'
            ? e.shiftKey
                ? 'rehacer'
                : 'deshacer'
            : tecla === 'y' && !e.shiftKey
              ? 'rehacer'
              : null;

    if (!hacia) {
        return;
    }

    // Escribiendo en un campo, Ctrl+Z es del campo. Con un modal abierto, también.
    const donde = e.target as HTMLElement | null;

    if (
        donde?.closest('input, textarea, select, [contenteditable="true"]') ||
        document.querySelector('[role="dialog"], [role="alertdialog"]')
    ) {
        return;
    }

    e.preventDefault();
    moverHistorial(hacia);
});

/** «Armar script»: un script nuevo con el nombre y el contenido de esta playlist. Lo puede hacer cualquiera. */
const { armarDesdePlaylist } = useScripts();

/*
 * «Fijar encabezado»: la portada, el título, los botones y los títulos de las
 * columnas quedan arriba al bajar por la lista. Sólo en pantallas medianas o
 * más grandes (en el celular taparía casi todo). Se recuerda en este
 * navegador, para todas las playlists.
 */
const encabezadoFijo = useLocalStorage('puya.encabezado-fijo', false);
const encabezado = ref<HTMLElement | null>(null);
const { height: altoEncabezado } = useElementSize(encabezado, undefined, {
    box: 'border-box',
});

/** «Duplicar»: una copia suya, «… copia». Lo puede hacer cualquiera que la vea. */
const duplicando = ref(false);

const duplicar = () =>
    router.post(
        PlaylistController.duplicar.url(props.playlist.id),
        {},
        {
            onStart: () => (duplicando.value = true),
            onFinish: () => (duplicando.value = false),
        },
    );

/*
 * Una copia local de las filas: al arrastrar o quitar, la pantalla cambia
 * enseguida y el servidor se entera después. Cuando llegan filas frescas,
 * mandan ellas.
 */
const filas = ref<FilaDePlaylist[]>([...props.items]);

/*
 * Elegir filas (temas, pausas y partes) para agregarlas a otra playlist, tal
 * cual. En la compu, clic elige (Ctrl/Cmd y Shift para varias) y doble clic
 * reproduce; en el celular, mantener apretada una fila entra en el modo
 * selección. Abajo aparece la barra con «Agregar a playlist».
 */
const lista = ref<HTMLElement | null>(null);
const paraElegir = computed(() =>
    filas.value.map((f) => ({
        id: f.item,
        titulo:
            f.tipo === 'pausa'
                ? `Pausa · ${textoDePausa(f.duracion)}`
                : f.parte
                  ? `${f.titulo} (parte ${f.parte})`
                  : f.titulo,
        pausa: f.tipo === 'pausa',
    })),
);
const seleccion = useSeleccion(() => paraElegir.value, lista);
const enModo = seleccion.enModo;
const elegir = (e: MouseEvent, i: number) =>
    seleccion.clic(e, paraElegir.value[i]);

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

/*
 * Los bloques: lo que quedó al insertar un grupo. Lo de cada bloque va
 * seguido, debajo de un encabezado con su nombre, y se mueve entero.
 */
const bloques = ref<BloqueDePlaylist[]>([...props.bloques]);
watch(
    () => props.bloques,
    (b) => (bloques.value = [...b]),
);

const entradas = computed(() => armarEntradas(filas.value, bloques.value));
type EncabezadoDeBloque = Extract<Entrada, { tipo: 'bloque' }>;

/** La sangría de lo que está adentro de un bloque. */
const sangria = (nivel: number) =>
    nivel ? { paddingLeft: `calc(0.75rem + ${nivel * 1.25}rem)` } : undefined;

const marcadas = computed(
    () => filas.value.filter((f) => !desmarcados.has(f.item)).length,
);

/** Los temas (sin las pausas): las pausas no llevan número ni cuentan. */
const temas = computed(() => filas.value.filter((f) => f.tipo === 'tema'));
const pausas = computed(() => filas.value.length - temas.value.length);
const temasMarcados = computed(
    () => temas.value.filter((f) => !desmarcados.has(f.item)).length,
);
const numeros = computed(
    () => new Map(temas.value.map((f, i) => [f.item, i + 1])),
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

const {
    actual,
    pausa,
    transcurrido,
    sonando,
    reproducir,
    alternar,
    tocarFila,
    enLaNube,
} = useReproductor();
const { estados } = useTraerDeLaNube();

/** Temas de álbumes que no están habilitados para quien mira: en gris, y no suenan. */
const noEscuchable = (f: FilaDePlaylist) => f.tipo === 'tema' && !f.escuchable;
const itemsNoEscuchables = computed(
    () => new Set(filas.value.filter(noEscuchable).map((f) => f.item)),
);

const saltear = (p: EnLaCola) =>
    p.item !== undefined &&
    (desmarcados.has(p.item) || itemsNoEscuchables.value.has(p.item));

/** La píldora de una pausa: su tiempo o, mientras corre, cuánto le falta. */
const textoDeLaPildora = (f: FilaDePausa) =>
    esLaActual(f) && pausa.value
        ? `faltan ${duracion(Math.ceil(f.duracion - transcurrido.value))}`
        : textoDePausa(f.duracion);

/*
 * La fila de una pausa es una sola celda ancha, que cubre las columnas que se
 * ven a cada ancho (Intérprete desde md, Álbum desde lg).
 */
const desdeMd = useMediaQuery('(min-width: 768px)');
const desdeLg = useMediaQuery('(min-width: 1024px)');
const anchoDeLaPausa = computed(
    () => 3 + (desdeMd.value ? 1 : 0) + (desdeLg.value ? 1 : 0),
);

const esLaActual = (f: FilaDePlaylist) => actual.value?.item === f.item;
const suenaEstaPlaylist = computed(
    () =>
        actual.value?.item !== undefined &&
        filas.value.some((f) => f.item === actual.value?.item),
);

const reproducirDesde = (i: number) => {
    if (noEscuchable(filas.value[i])) {
        toast.info('Ese tema no está habilitado en tus lugares.');

        return;
    }

    if (esLaActual(filas.value[i])) {
        alternar();

        return;
    }

    reproducir(filas.value, i, { saltear, playlist: props.playlist.id });
};

const reproducirTodo = () =>
    suenaEstaPlaylist.value
        ? alternar()
        : reproducir(filas.value, 0, { saltear, playlist: props.playlist.id });

/* ---------- Editar (el dueño o un admin) ---------- */

const visitaQuieta = {
    preserveScroll: true,
    preserveState: true,
    // El historial también: cada cambio cambia lo que deshace el botón.
    only: ['items', 'bloques', 'playlist', 'playlists', 'historial'],
};

/** Una pausa nueva (con su nota) después de `despuesDe` (un ítem), o al final. */
const agregarPausa = (
    segundos: number,
    nota: string | null,
    despuesDe?: number,
) => {
    router.post(
        PlaylistController.agregarPausa.url(props.playlist.id),
        { segundos, nota, despues_de: despuesDe ?? null },
        {
            ...visitaQuieta,
            onError: (e) =>
                toast.error(
                    e.segundos ?? e.nota ?? 'No se pudo agregar la pausa.',
                ),
        },
    );
};

const cambiarPausa = (
    f: FilaDePausa,
    segundos: number,
    nota: string | null,
) => {
    if (segundos === f.duracion && nota === f.nota) {
        return;
    }

    filas.value = filas.value.map((x) =>
        x.item === f.item ? { ...f, duracion: segundos, nota } : x,
    );

    router.patch(
        PlaylistController.cambiarPausa.url({
            playlist: props.playlist.id,
            item: f.item,
        }),
        { segundos, nota },
        {
            ...visitaQuieta,
            onError: (e) => {
                toast.error(
                    e.segundos ?? e.nota ?? 'No se pudo cambiar la pausa.',
                );
                router.reload({ only: ['items', 'bloques', 'historial'] });
            },
        },
    );
};

/* ---------- Dividir un tema en partes ---------- */

const urlDelItem = (f: TemaDePlaylist) => ({
    playlist: props.playlist.id,
    item: f.item,
});

/** Corta el tema en el segundo `en` del archivo: quedan dos partes seguidas. */
const dividir = (f: TemaDePlaylist, en: number) =>
    router.post(
        PlaylistController.dividir.url(urlDelItem(f)),
        { en },
        {
            ...visitaQuieta,
            onSuccess: () =>
                toast.success(
                    'Listo: quedó en dos partes. Si querés, poné una pausa entre las dos.',
                ),
            onError: (e) => toast.error(e.en ?? 'No se pudo dividir el tema.'),
        },
    );

const ajustarTramo = (f: TemaDePlaylist, desde: number, hasta: number) =>
    router.patch(
        PlaylistController.cambiarTramo.url(urlDelItem(f)),
        { desde, hasta },
        {
            ...visitaQuieta,
            onError: (e) =>
                toast.error(
                    e.desde ?? e.hasta ?? 'No se pudo cambiar la parte.',
                ),
        },
    );

const unirPartes = (f: TemaDePlaylist) =>
    router.post(
        PlaylistController.unir.url(urlDelItem(f)),
        {},
        {
            ...visitaQuieta,
            onError: () => toast.error('No se pudieron unir las partes.'),
        },
    );

/** «0:00–12:30»: el tramo de una parte, en el tiempo del tema entero. */
const tramo = (f: TemaDePlaylist) =>
    `${duracion(f.desde ?? 0)}–${duracion(f.hasta ?? f.duracionTema)}`;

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
            // Al arrastrar un bloque, lo suyo se esconde: se mueve el encabezado solo.
            onStart: ({ item }) => {
                const clave = item.dataset.clave ?? '';
                arrastrandoBloque.value = clave.startsWith('b')
                    ? Number(clave.slice(1))
                    : null;
            },
            onEnd: ({ item, from, oldIndex, newIndex }) => {
                const enPantalla = Array.from(from.children).map(
                    (tr) => (tr as HTMLElement).dataset.clave ?? '',
                );
                arrastrandoBloque.value = null;

                if (
                    oldIndex === undefined ||
                    newIndex === undefined ||
                    oldIndex === newIndex
                ) {
                    return;
                }

                // Sortable movió la fila; se la devuelve y la mueve Vue.
                from.removeChild(item);
                from.insertBefore(item, from.children[oldIndex] ?? null);

                const orden = ordenNuevo(
                    entradas.value,
                    enPantalla,
                    item.dataset.clave ?? '',
                );

                if (!orden) {
                    return;
                }

                // En pantalla enseguida; el servidor se entera después.
                const porItem = new Map(filas.value.map((f) => [f.item, f]));
                const padres = new Map(
                    orden
                        .filter((o) => o.tipo === 'bloque')
                        .map((o) => [o.id, o.en]),
                );
                filas.value = orden
                    .filter((o) => o.tipo === 'item')
                    .map((o) => ({ ...porItem.get(o.id)!, bloque: o.en }));
                bloques.value = bloques.value.map((b) => ({
                    ...b,
                    padre: padres.get(b.id) ?? null,
                }));

                router.put(
                    PlaylistController.ordenar.url(props.playlist.id),
                    { orden },
                    {
                        ...visitaQuieta,
                        onError: (e) => {
                            toast.error(
                                e.orden ?? 'No se pudo guardar el orden.',
                            );
                            router.reload({
                                only: ['items', 'bloques', 'historial'],
                            });
                        },
                    },
                );
            },
        });
    },
    { flush: 'post' },
);

onBeforeUnmount(() => sortable?.destroy());

/** El bloque que se está arrastrando: lo suyo se esconde mientras tanto. */
const arrastrandoBloque = ref<number | null>(null);
const escondida = (e: Entrada) =>
    arrastrandoBloque.value !== null &&
    e.dentro.includes(arrastrandoBloque.value);

/* ---------- Grupos y bloques ---------- */

/** Los grupos que se pueden insertar acá (no éste mismo). */
const grupos = computed(() =>
    page.props.playlists.filter((p) => p.grupo && p.id !== props.playlist.id),
);

/** Donde se puede insertar este grupo: las playlists y grupos que edito. */
const destinos = computed(() =>
    page.props.playlists.filter(
        (p) => p.editable && p.id !== props.playlist.id,
    ),
);

const insertarGrupo = (grupo: number) =>
    router.post(
        PlaylistController.insertarGrupo.url(props.playlist.id),
        { grupo },
        {
            ...visitaQuieta,
            onError: (e) => toast.error(e.grupo ?? 'No se pudo insertar.'),
        },
    );

/** Desde un grupo: insertarlo en otra playlist (sin moverse de acá). */
const insertarEn = (destino: number) =>
    router.post(
        PlaylistController.insertarGrupo.url(destino),
        { grupo: props.playlist.id },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['playlists'],
            onError: (e) => toast.error(e.grupo ?? 'No se pudo insertar.'),
        },
    );

const urlDelBloque = (b: BloqueDePlaylist) => ({
    playlist: props.playlist.id,
    bloque: b.id,
});

const desagrupar = (b: BloqueDePlaylist) =>
    router.post(
        PlaylistController.desagrupar.url(urlDelBloque(b)),
        {},
        {
            ...visitaQuieta,
            onError: () => toast.error('No se pudo desagrupar.'),
        },
    );

const cuantoTiene = (e: EncabezadoDeBloque) => temasYPausas(e.temas, e.pausas);

const quitarBloque = async (e: EncabezadoDeBloque) => {
    if (
        !(await confirmar({
            titulo: `¿Quitar «${e.bloque.nombre}» de la playlist?`,
            mensaje: `Se va todo lo que tiene (${cuantoTiene(e)}). Lo podés deshacer.`,
            accion: 'Quitar',
            peligro: true,
        }))
    ) {
        return;
    }

    router.delete(
        PlaylistController.quitarBloque.url(urlDelBloque(e.bloque)),
        visitaQuieta,
    );
};

/** El checkbox del encabezado: marca o desmarca todo lo del bloque (sólo para quien mira). */
const estadoDelBloque = (e: EncabezadoDeBloque): boolean | 'indeterminate' => {
    const marcados = e.items.filter((i) => !desmarcados.has(i)).length;

    return marcados === e.items.length
        ? true
        : marcados === 0
          ? false
          : 'indeterminate';
};

const marcarBloque = async (e: EncabezadoDeBloque, marcada: boolean) => {
    const antes = e.items.filter((i) => desmarcados.has(i));

    for (const i of e.items) {
        if (marcada) {
            desmarcados.delete(i);
        } else {
            desmarcados.add(i);
        }
    }

    try {
        const { status } = await pedirJson(
            PlaylistController.marcarTodos.url(props.playlist.id),
            { method: 'PUT', body: { marcada, items: e.items } },
        );

        if (status !== 200) {
            throw new Error(String(status));
        }
    } catch {
        for (const i of e.items) {
            if (antes.includes(i)) {
                desmarcados.add(i);
            } else {
                desmarcados.delete(i);
            }
        }
        toast.error('No se pudo guardar. Probá de nuevo.');
    }
};

/** Un clic en el encabezado elige todo lo del bloque (para copiarlo o guardarlo como grupo). */
const elegirBloque = (ev: MouseEvent, e: EncabezadoDeBloque) => {
    if (
        (ev.target as HTMLElement).closest(
            'a, button, input, label, [data-manija], [role="checkbox"]',
        )
    ) {
        return;
    }

    seleccion.elegirVarias(ev, e.items);
};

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

const borrar = async () => {
    if (
        await confirmar({
            titulo: props.playlist.esGrupo
                ? `¿Borrar el grupo «${props.playlist.nombre}»?`
                : `¿Borrar la playlist «${props.playlist.nombre}»?`,
            mensaje: props.playlist.esGrupo
                ? 'Las playlists donde ya lo insertaste no cambian: tienen su copia.'
                : 'Los temas siguen en la biblioteca.',
            accion: 'Borrar',
            peligro: true,
        })
    ) {
        router.delete(PlaylistController.destroy.url(props.playlist.id));
    }
};

/* ---------- Carpeta ---------- */

const page = usePage();

/** Las carpetas a las que la puedo pasar (no la suya). */
const otrasCarpetas = computed(() =>
    page.props.carpetas.filter(
        (c) => c.editable && c.id !== props.playlist.carpeta?.id,
    ),
);

const recargarCarpeta = {
    preserveScroll: true,
    preserveState: true,
    only: ['playlist', 'lugares', 'playlists', 'carpetas'],
};

const moverACarpeta = (id: number) =>
    router.post(
        CarpetaController.ponerPlaylist.url(id),
        { playlist_id: props.playlist.id },
        recargarCarpeta,
    );

const sacarDeCarpeta = async () => {
    const carpeta = props.playlist.carpeta;

    if (
        carpeta &&
        (await confirmar({
            titulo: `¿Sacar «${props.playlist.nombre}» de «${carpeta.nombre}»?`,
            mensaje:
                'Queda suelta, y la ven solo su dueño y el superadmin hasta que un admin la habilite.',
            accion: 'Sacar',
        }))
    ) {
        router.delete(
            CarpetaController.sacarPlaylist.url({
                carpeta: carpeta.id,
                playlist: props.playlist.id,
            }),
            recargarCarpeta,
        );
    }
};

const verInterprete = (nombre: string) => interpretes({ query: { nombre } });

/* ---------- Soltar canciones o un álbum sobre la página ---------- */

const soltarTemas = useArrastrarAPlaylist();
const encima = ref(false);

const alPasarTemas = (e: DragEvent) => {
    if (!props.playlist.editable || !soltarTemas.traeTemas(e)) {
        return;
    }

    e.preventDefault();
    e.dataTransfer!.dropEffect = 'copy';
    encima.value = true;
};

const alSalirTemas = (e: DragEvent) => {
    // Pasar de un hijo a otro también dispara dragleave: sólo cuenta salir.
    if (!(e.currentTarget as HTMLElement).contains(e.relatedTarget as Node)) {
        encima.value = false;
    }
};

const alSoltarTemas = (e: DragEvent) => {
    encima.value = false;

    if (!props.playlist.editable || !soltarTemas.traeTemas(e)) {
        return;
    }

    e.preventDefault();
    soltarTemas.soltar(e, props.playlist);
};
</script>

<template>
    <Head :title="playlist.nombre" />

    <div
        class="relative min-h-full space-y-6 py-4 md:py-6"
        :style="{ '--alto-encabezado': `${Math.ceil(altoEncabezado)}px` }"
        data-test="pagina-playlist"
        @dragover="alPasarTemas"
        @dragleave="alSalirTemas"
        @drop="alSoltarTemas"
    >
        <div
            v-if="encima"
            class="pointer-events-none absolute inset-0 z-20 flex justify-center rounded-lg border-2 border-dashed border-primary bg-background/80"
        >
            <p
                class="sticky top-[40vh] mt-32 h-fit rounded-full bg-primary px-4 py-1.5 text-sm font-medium text-primary-foreground shadow"
            >
                Soltá para agregar a «{{ playlist.nombre }}»
            </p>
        </div>

        <header
            ref="encabezado"
            class="relative flex flex-col gap-6 px-4 sm:flex-row sm:items-end md:px-6"
            :class="
                encabezadoFijo
                    ? 'md:sticky md:top-16 md:z-10 md:-mt-6 md:bg-background md:pt-6 md:pb-3'
                    : ''
            "
            data-test="encabezado-playlist"
        >
            <!-- Fijar el encabezado al bajar por la lista (compu y tablet). -->
            <label
                class="absolute top-0 right-4 hidden cursor-pointer items-center gap-1.5 text-xs text-muted-foreground select-none hover:text-foreground md:right-6 md:flex"
                :class="encabezadoFijo ? 'md:top-2' : ''"
                title="Deja la portada, el título y los títulos de las columnas arriba al bajar por la lista"
            >
                <Checkbox
                    v-model="encabezadoFijo"
                    class="size-3.5"
                    data-test="fijar-encabezado"
                />
                Fijar encabezado
            </label>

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
                    class="flex min-w-0 items-center gap-1 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    <template v-if="playlist.carpeta">
                        <Link
                            :href="verCarpeta(playlist.carpeta.id)"
                            class="inline-flex min-w-0 items-center gap-1 hover:text-foreground hover:underline"
                            data-test="miga-carpeta"
                        >
                            <Folder class="size-3.5 shrink-0" />
                            <span class="truncate normal-case">{{
                                playlist.carpeta.nombre
                            }}</span>
                        </Link>
                        <ChevronRight class="size-3.5 shrink-0" />
                    </template>
                    <template v-if="playlist.esGrupo">
                        <Boxes class="size-3.5 shrink-0" />
                        Grupo
                    </template>
                    <template v-else>Playlist</template>
                </p>
                <h1 class="text-2xl font-bold wrap-break-word md:text-3xl">
                    {{ playlist.nombre }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    De {{ playlist.mia ? 'vos' : playlist.autor }} ·
                    {{ temas.length }}
                    {{ temas.length === 1 ? 'tema' : 'temas' }}
                    <template v-if="pausas">
                        · {{ pausas }} {{ pausas === 1 ? 'pausa' : 'pausas' }}
                    </template>
                    <template v-if="filas.length">
                        · {{ duracionLarga(playlist.duracionTotal) }}
                    </template>
                    <template v-if="temasMarcados < temas.length">
                        · escuchás {{ temasMarcados }}
                    </template>
                </p>
                <EtiquetaDeLugares
                    v-if="playlist.mia || lugares.puedeHabilitar"
                    :se-ve-en="lugares.seVeEn"
                    que="playlist"
                />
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
                        :disabled="!temasMarcados"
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
                    <Button
                        v-if="filas.length"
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
                        variant="outline"
                        title="Una copia de esta playlist, a tu nombre, para cambiarla sin tocar la original"
                        data-test="duplicar-playlist"
                        :disabled="duplicando"
                        @click="duplicar"
                    >
                        <Copy class="size-4" />
                        Duplicar
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        title="Un archivo con esta playlist, para guardarlo o cargarlo después desde «Exportar e importar»"
                        as-child
                    >
                        <a
                            :href="RespaldoController.playlist.url(playlist.id)"
                            data-test="exportar-playlist"
                        >
                            <FileJson class="size-4" />
                            Exportar
                        </a>
                    </Button>
                    <!-- Un grupo se inserta (copiado) en otra playlist. -->
                    <DropdownMenu
                        v-if="playlist.esGrupo && filas.length"
                        :modal="false"
                    >
                        <DropdownMenuTrigger as-child>
                            <Button
                                size="sm"
                                variant="outline"
                                title="Una copia de este grupo, al final de otra playlist"
                                data-test="insertar-en"
                            >
                                <Boxes class="size-4" />
                                Insertar en…
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="start"
                            class="max-h-80 w-64 overflow-y-auto"
                        >
                            <DropdownMenuLabel
                                class="text-xs text-muted-foreground"
                            >
                                Se copia al final de…
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="p in destinos"
                                :key="p.id"
                                @select="insertarEn(p.id)"
                            >
                                <Boxes v-if="p.grupo" class="size-4" />
                                <ListMusic v-else class="size-4" />
                                <span class="truncate">{{ p.nombre }}</span>
                                <span
                                    v-if="!p.mia"
                                    class="ml-auto truncate text-xs text-muted-foreground"
                                    >{{ p.autor }}</span
                                >
                            </DropdownMenuItem>
                            <p
                                v-if="!destinos.length"
                                class="px-2 py-1.5 text-sm text-muted-foreground"
                            >
                                No hay playlists que puedas cambiar.
                            </p>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <HabilitarEnLugares
                        v-if="lugares.puedeHabilitar"
                        tipo="playlist"
                        :id="playlist.id"
                        :lugares="lugares"
                    />
                    <template v-if="playlist.editable">
                        <div
                            v-if="historial"
                            class="flex items-center"
                            role="group"
                            aria-label="Historial de cambios"
                        >
                            <Button
                                size="sm"
                                variant="outline"
                                class="rounded-r-none"
                                :disabled="
                                    !historial.deshacer || moviendoHistorial
                                "
                                :title="
                                    tituloDeHistorial(
                                        'Deshacer',
                                        historial.deshacer,
                                    ) + (historial.deshacer ? ' · Ctrl+Z' : '')
                                "
                                data-test="deshacer"
                                @click="moverHistorial('deshacer')"
                            >
                                <Undo2 class="size-4" />
                                <span class="sr-only">Deshacer</span>
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="-ml-px rounded-l-none"
                                :disabled="
                                    !historial.rehacer || moviendoHistorial
                                "
                                :title="
                                    tituloDeHistorial(
                                        'Rehacer',
                                        historial.rehacer,
                                    ) +
                                    (historial.rehacer ? ' · Ctrl+Shift+Z' : '')
                                "
                                data-test="rehacer"
                                @click="moverHistorial('rehacer')"
                            >
                                <Redo2 class="size-4" />
                                <span class="sr-only">Rehacer</span>
                            </Button>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="abrirEditar"
                        >
                            <Pencil class="size-4" />
                            Editar
                        </Button>
                        <EditorDePausa
                            titulo="Una pausa al final"
                            @elegir="(s, n) => agregarPausa(s, n)"
                        >
                            <Button
                                size="sm"
                                variant="outline"
                                title="Un silencio entre dos temas: se agrega al final y lo arrastrás a su lugar"
                                data-test="agregar-pausa"
                            >
                                <Hourglass class="size-4" />
                                Agregar pausa
                            </Button>
                        </EditorDePausa>
                        <DropdownMenu :modal="false">
                            <DropdownMenuTrigger as-child>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    title="Una copia de un grupo al final, en un bloque que se mueve entero"
                                    data-test="insertar-grupo"
                                >
                                    <Boxes class="size-4" />
                                    Insertar grupo
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                class="max-h-80 w-64 overflow-y-auto"
                            >
                                <DropdownMenuLabel
                                    class="text-xs text-muted-foreground"
                                >
                                    Se copia al final
                                </DropdownMenuLabel>
                                <DropdownMenuItem
                                    v-for="g in grupos"
                                    :key="g.id"
                                    @select="insertarGrupo(g.id)"
                                >
                                    <Boxes class="size-4" />
                                    <span class="truncate">{{ g.nombre }}</span>
                                    <span
                                        v-if="!g.mia"
                                        class="ml-auto truncate text-xs text-muted-foreground"
                                        >{{ g.autor }}</span
                                    >
                                </DropdownMenuItem>
                                <p
                                    v-if="!grupos.length"
                                    class="max-w-60 px-2 py-1.5 text-sm text-muted-foreground"
                                >
                                    Todavía no hay grupos. Elegí unas filas y
                                    usá «Agregar a playlist › Nuevo grupo», o
                                    creá uno con el + de la barra.
                                </p>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <DropdownMenu
                            v-if="otrasCarpetas.length || playlist.carpeta"
                            :modal="false"
                        >
                            <DropdownMenuTrigger as-child>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    data-test="menu-carpeta"
                                >
                                    <FolderInput class="size-4" />
                                    Carpeta…
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                class="max-h-80 w-64 overflow-y-auto"
                            >
                                <template v-if="otrasCarpetas.length">
                                    <DropdownMenuLabel
                                        class="text-xs text-muted-foreground"
                                    >
                                        Mover a carpeta
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem
                                        v-for="c in otrasCarpetas"
                                        :key="c.id"
                                        @select="moverACarpeta(c.id)"
                                    >
                                        <Folder class="size-4" />
                                        <span class="truncate">{{
                                            c.nombre
                                        }}</span>
                                    </DropdownMenuItem>
                                </template>
                                <template v-if="playlist.carpeta">
                                    <DropdownMenuSeparator
                                        v-if="otrasCarpetas.length"
                                    />
                                    <DropdownMenuItem
                                        data-test="sacar-de-carpeta"
                                        @select="sacarDeCarpeta"
                                    >
                                        <FolderMinus class="size-4" />
                                        Sacar de la carpeta
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-destructive hover:text-destructive"
                            @click="borrar"
                        >
                            <Trash2 class="size-4" />
                            {{
                                playlist.esGrupo
                                    ? 'Borrar grupo'
                                    : 'Borrar playlist'
                            }}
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
                un álbum, o desde Canciones<template v-if="!playlist.esGrupo"
                    >, o insertale un grupo</template
                >.
            </template>
            <template v-else>
                {{
                    playlist.esGrupo
                        ? 'Este grupo está vacío.'
                        : 'Esta playlist está vacía.'
                }}
            </template>
        </div>

        <div v-else ref="lista" class="px-1 md:px-3">
            <table class="w-full table-fixed text-sm" data-test="playlist">
                <thead>
                    <tr
                        :class="
                            encabezadoFijo
                                ? 'md:[&>th]:top-[calc(4rem+var(--alto-encabezado))]'
                                : ''
                        "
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
                        <th v-if="playlist.editable" scope="col" class="w-16">
                            <span class="sr-only">Dividir y quitar</span>
                        </th>
                    </tr>
                </thead>
                <tbody ref="cuerpo">
                    <template v-for="e in entradas" :key="e.clave">
                        <!--
                            El encabezado de un bloque (un grupo insertado): su
                            nombre, «Desagrupar» y la manija, que lo mueve con
                            todo lo suyo. Un clic elige todo lo del bloque.
                        -->
                        <tr
                            v-if="e.tipo === 'bloque'"
                            class="group border-b border-border/50 bg-muted/60 select-none"
                            :class="{
                                hidden: escondida(e),
                                'bg-primary/20!':
                                    e.items.length > 0 &&
                                    e.items.every((i) =>
                                        seleccion.estaElegida(i),
                                    ),
                            }"
                            :data-clave="e.clave"
                            :data-test="`bloque-${e.bloque.id}`"
                            @click="elegirBloque($event, e)"
                        >
                            <td
                                class="py-1.5 pl-3"
                                :class="{
                                    'shadow-[inset_3px_0_0_var(--color-primary)]':
                                        e.nivel > 0,
                                }"
                            >
                                <Checkbox
                                    :model-value="estadoDelBloque(e)"
                                    :aria-label="`Escuchar todo «${e.bloque.nombre}»`"
                                    title="Marcar o desmarcar todo el bloque (sólo para vos)"
                                    @update:model-value="
                                        marcarBloque(
                                            e,
                                            estadoDelBloque(e) !== true,
                                        )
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
                            </td>
                            <td v-if="playlist.editable" class="py-1.5">
                                <span
                                    data-manija
                                    class="flex cursor-grab touch-none items-center justify-center text-muted-foreground/70 hover:text-foreground active:cursor-grabbing"
                                    :aria-label="`Mover «${e.bloque.nombre}» entero`"
                                    title="Arrastrar para mover el bloque entero"
                                >
                                    <GripVertical class="size-4" />
                                </span>
                            </td>
                            <td class="py-1 text-center">
                                <button
                                    type="button"
                                    class="inline-flex size-6 items-center justify-center rounded hover:bg-foreground/10"
                                    :aria-label="`Reproducir desde «${e.bloque.nombre}»`"
                                    title="Reproducir desde acá"
                                    @click="reproducirDesde(e.indices[0])"
                                >
                                    <Boxes
                                        class="size-4 text-muted-foreground group-hover:hidden"
                                    />
                                    <Play
                                        class="hidden size-3.5 fill-current group-hover:block"
                                    />
                                </button>
                            </td>
                            <td
                                :colspan="anchoDeLaPausa - 2"
                                class="px-3 py-1.5"
                                :style="sangria(e.nivel)"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="truncate font-medium"
                                        :title="e.bloque.nombre"
                                        >{{ e.bloque.nombre }}</span
                                    >
                                    <span
                                        class="hidden shrink-0 text-xs text-muted-foreground sm:inline"
                                        >{{ cuantoTiene(e) }}</span
                                    >
                                    <Button
                                        v-if="playlist.editable"
                                        size="sm"
                                        variant="ghost"
                                        class="h-6 shrink-0 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                                        title="Deshace el bloque: lo que tiene queda en su lugar, suelto"
                                        :data-test="`desagrupar-${e.bloque.id}`"
                                        @click="desagrupar(e.bloque)"
                                    >
                                        <Ungroup class="size-3.5" />
                                        <span class="max-sm:sr-only">
                                            Desagrupar</span
                                        >
                                    </Button>
                                </div>
                            </td>
                            <td
                                class="px-3 py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ duracion(e.duracion) }}
                            </td>
                            <td
                                v-if="playlist.editable"
                                class="py-1 text-center"
                            >
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                    :aria-label="`Quitar «${e.bloque.nombre}» entero de la playlist`"
                                    :data-test="`quitar-bloque-${e.bloque.id}`"
                                    @click="quitarBloque(e)"
                                >
                                    <X class="size-4" />
                                </Button>
                            </td>
                        </tr>

                        <template v-else>
                            <template v-for="f in [e.fila]" :key="f.item">
                                <!-- Una pausa: un separador con su tiempo en una píldora. -->
                                <tr
                                    v-if="f.tipo === 'pausa'"
                                    class="group select-none [-webkit-touch-callout:none]"
                                    :data-clave="e.clave"
                                    :class="{
                                        hidden: escondida(e),
                                        'text-muted-foreground/60':
                                            desmarcados.has(f.item),
                                        'bg-primary/20': seleccion.estaElegida(
                                            f.item,
                                        ),
                                    }"
                                    :aria-current="
                                        esLaActual(f) ? 'true' : undefined
                                    "
                                    :data-test="`pausa-${f.item}`"
                                    :aria-selected="
                                        seleccion.estaElegida(f.item)
                                    "
                                    @click="
                                        elegir($event, e.indice) ||
                                        tocarFila($event, () =>
                                            reproducirDesde(e.indice),
                                        )
                                    "
                                    @pointerdown="
                                        seleccion.alApretar(
                                            $event,
                                            paraElegir[e.indice],
                                        )
                                    "
                                    @contextmenu="seleccion.alMenu"
                                    @dblclick="
                                        tocarFila($event, () =>
                                            reproducirDesde(e.indice),
                                        )
                                    "
                                >
                                    <td
                                        class="py-0.5 pl-3"
                                        :class="{
                                            'shadow-[inset_3px_0_0_var(--color-primary)]':
                                                e.nivel > 0,
                                        }"
                                    >
                                        <Checkbox
                                            :model-value="
                                                !desmarcados.has(f.item)
                                            "
                                            aria-label="Escuchar esta pausa"
                                            @update:model-value="
                                                (v) => marcar(f, v === true)
                                            "
                                        />
                                    </td>
                                    <td v-if="playlist.editable" class="py-0.5">
                                        <span
                                            data-manija
                                            class="flex cursor-grab touch-none items-center justify-center text-muted-foreground/50 hover:text-foreground active:cursor-grabbing"
                                            aria-label="Mover la pausa"
                                            title="Arrastrar para mover"
                                        >
                                            <GripVertical class="size-4" />
                                        </span>
                                    </td>
                                    <td
                                        :colspan="anchoDeLaPausa"
                                        class="py-0.5"
                                    >
                                        <!--
                                    Con nota, en el celular las líneas se
                                    achican para dejarle lugar.
                                -->
                                        <div
                                            class="flex items-center gap-3 px-3"
                                            :class="{
                                                'max-sm:gap-2 max-sm:px-1':
                                                    f.nota,
                                            }"
                                            :style="sangria(e.nivel)"
                                        >
                                            <span
                                                class="flex-1 border-t border-dashed border-muted-foreground/30"
                                                :class="{
                                                    'min-w-6 max-sm:w-2 max-sm:min-w-0 max-sm:flex-none':
                                                        f.nota,
                                                }"
                                            />
                                            <EditorDePausa
                                                v-if="playlist.editable"
                                                titulo="Duración de la pausa"
                                                :segundos="f.duracion"
                                                :nota="f.nota"
                                                @elegir="
                                                    (s, n) =>
                                                        cambiarPausa(f, s, n)
                                                "
                                            >
                                                <button
                                                    type="button"
                                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs tabular-nums transition-colors hover:bg-muted data-[state=open]:bg-muted"
                                                    :class="
                                                        esLaActual(f)
                                                            ? 'border-primary/40 bg-primary/10 font-medium text-foreground'
                                                            : 'border-border bg-background text-muted-foreground'
                                                    "
                                                    :aria-label="`Pausa de ${textoDePausa(f.duracion)}: cambiar la duración`"
                                                    data-test="pildora"
                                                >
                                                    <Hourglass
                                                        class="size-3"
                                                        :class="{
                                                            'animate-pulse':
                                                                esLaActual(f) &&
                                                                sonando,
                                                        }"
                                                    />
                                                    Pausa ·
                                                    {{ textoDeLaPildora(f) }}
                                                </button>
                                            </EditorDePausa>
                                            <span
                                                v-else
                                                class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs tabular-nums"
                                                :class="
                                                    esLaActual(f)
                                                        ? 'border-primary/40 bg-primary/10 font-medium text-foreground'
                                                        : 'border-border bg-background text-muted-foreground'
                                                "
                                                data-test="pildora"
                                            >
                                                <Hourglass
                                                    class="size-3"
                                                    :class="{
                                                        'animate-pulse':
                                                            esLaActual(f) &&
                                                            sonando,
                                                    }"
                                                />
                                                Pausa ·
                                                {{ textoDeLaPildora(f) }}
                                            </span>
                                            <!-- Para qué es: al lado de la píldora. -->
                                            <span
                                                v-if="f.nota"
                                                class="min-w-0 truncate text-xs italic"
                                                :class="
                                                    esLaActual(f)
                                                        ? 'text-foreground'
                                                        : 'text-muted-foreground'
                                                "
                                                :title="f.nota"
                                                data-test="nota-pausa"
                                                >{{ f.nota }}</span
                                            >
                                            <span
                                                class="flex-1 border-t border-dashed border-muted-foreground/30"
                                                :class="{
                                                    'min-w-6 max-sm:hidden':
                                                        f.nota,
                                                }"
                                            />
                                        </div>
                                    </td>
                                    <td
                                        v-if="playlist.editable"
                                        class="py-0.5 text-center"
                                    >
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                            aria-label="Quitar la pausa"
                                            @click="quitar(f)"
                                        >
                                            <X class="size-4" />
                                        </Button>
                                    </td>
                                </tr>

                                <tr
                                    v-else
                                    class="group relative border-b border-border/50 select-none [-webkit-touch-callout:none] odd:bg-muted/30 hover:bg-muted/60"
                                    :data-clave="e.clave"
                                    :class="{
                                        hidden: escondida(e),
                                        'bg-primary/20! hover:bg-primary/25!':
                                            seleccion.estaElegida(f.item),
                                        'bg-muted! font-medium':
                                            esLaActual(f) &&
                                            !seleccion.estaElegida(f.item),
                                        'font-medium': esLaActual(f),
                                        'text-muted-foreground/60':
                                            desmarcados.has(f.item),
                                        'opacity-45': !f.escuchable,
                                    }"
                                    :title="
                                        f.escuchable
                                            ? undefined
                                            : 'No está habilitado en tus lugares: no suena'
                                    "
                                    :aria-current="
                                        esLaActual(f) ? 'true' : undefined
                                    "
                                    :data-test="`item-${f.item}`"
                                    :data-escuchable="f.escuchable"
                                    :aria-selected="
                                        seleccion.estaElegida(f.item)
                                    "
                                    @click="
                                        elegir($event, e.indice) ||
                                        tocarFila($event, () =>
                                            reproducirDesde(e.indice),
                                        )
                                    "
                                    @pointerdown="
                                        seleccion.alApretar(
                                            $event,
                                            paraElegir[e.indice],
                                        )
                                    "
                                    @contextmenu="seleccion.alMenu"
                                    @dblclick="
                                        tocarFila($event, () =>
                                            reproducirDesde(e.indice),
                                        )
                                    "
                                >
                                    <td
                                        class="py-1.5 pl-3"
                                        :class="{
                                            'shadow-[inset_3px_0_0_var(--color-primary)]':
                                                e.nivel > 0,
                                        }"
                                    >
                                        <Checkbox
                                            :model-value="
                                                !desmarcados.has(f.item)
                                            "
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
                                            @click="reproducirDesde(e.indice)"
                                        >
                                            <AudioLines
                                                v-if="esLaActual(f) && sonando"
                                                class="size-4 group-hover:hidden"
                                            />
                                            <span
                                                v-else
                                                class="text-xs text-muted-foreground tabular-nums group-hover:hidden"
                                                >{{ numeros.get(f.item) }}</span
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
                                    <td
                                        class="px-3 py-1.5"
                                        :style="sangria(e.nivel)"
                                    >
                                        <div
                                            class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5"
                                        >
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
                                                v-if="
                                                    estados[f.id] === 'trayendo'
                                                "
                                                class="size-3.5 shrink-0 animate-spin text-muted-foreground"
                                                aria-label="Trayendo de la nube"
                                            />
                                            <Cloud
                                                v-else-if="enLaNube(f)"
                                                class="size-3.5 shrink-0 text-muted-foreground/60"
                                                aria-label="Está en la nube: se trae al escucharla"
                                            />
                                            <!-- Una parte de un tema dividido: cuál y qué tramo. -->
                                            <EditorDeTramo
                                                v-if="
                                                    f.parte && playlist.editable
                                                "
                                                :tema="f"
                                                modo="ajustar"
                                                align="start"
                                                @ajustar="
                                                    (d, h) =>
                                                        ajustarTramo(f, d, h)
                                                "
                                                @unir="unirPartes(f)"
                                            >
                                                <button
                                                    type="button"
                                                    class="shrink-0 rounded-full border px-2 py-px text-[11px] whitespace-nowrap text-muted-foreground tabular-nums hover:bg-foreground/5 hover:text-foreground"
                                                    :title="`Cambiar dónde empieza y termina la parte ${f.parte}`"
                                                    :data-test="`parte-${f.item}`"
                                                >
                                                    Parte {{ f.parte }} ·
                                                    {{ tramo(f) }}
                                                </button>
                                            </EditorDeTramo>
                                            <span
                                                v-else-if="f.parte"
                                                class="shrink-0 rounded-full border px-2 py-px text-[11px] whitespace-nowrap text-muted-foreground tabular-nums"
                                                :data-test="`parte-${f.item}`"
                                            >
                                                Parte {{ f.parte }} ·
                                                {{ tramo(f) }}
                                            </span>
                                        </div>
                                        <p
                                            class="truncate text-xs opacity-70 md:hidden"
                                        >
                                            {{ f.interprete ?? '' }}
                                        </p>
                                    </td>
                                    <td
                                        class="hidden truncate px-3 py-1.5 md:table-cell"
                                    >
                                        <Link
                                            v-if="f.interprete"
                                            :href="verInterprete(f.interprete)"
                                            class="hover:underline"
                                            :title="f.interprete"
                                        >
                                            {{ f.interprete }}
                                        </Link>
                                    </td>
                                    <td
                                        class="hidden truncate px-3 py-1.5 lg:table-cell"
                                    >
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
                                    <td
                                        v-if="playlist.editable"
                                        class="py-1 text-center"
                                    >
                                        <div
                                            class="flex items-center justify-center"
                                        >
                                            <EditorDeTramo
                                                :tema="f"
                                                modo="dividir"
                                                @dividir="
                                                    (en) => dividir(f, en)
                                                "
                                            >
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-foreground focus-visible:opacity-100 data-[state=open]:opacity-100 [@media(hover:none)]:opacity-100"
                                                    :aria-label="`Dividir ${f.titulo} en partes`"
                                                    title="Dividir en partes"
                                                    :data-test="`dividir-${f.item}`"
                                                >
                                                    <Scissors class="size-4" />
                                                </Button>
                                            </EditorDeTramo>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                class="size-7 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                                :aria-label="`Quitar ${f.titulo} de la playlist`"
                                                @click="quitar(f)"
                                            >
                                                <X class="size-4" />
                                            </Button>
                                        </div>

                                        <!--
                                «+ Pausa», en el borde de abajo de la fila: una
                                pausa entre este tema y el que sigue. Sólo con
                                mouse; en el celular está el botón de arriba.
                            -->
                                        <div
                                            class="pointer-events-none absolute inset-x-0 -bottom-px z-10 flex h-0 items-center justify-start pl-24 [@media(hover:none)]:hidden"
                                        >
                                            <EditorDePausa
                                                :titulo="`Pausa después de «${f.titulo}»`"
                                                @elegir="
                                                    (s, n) =>
                                                        agregarPausa(
                                                            s,
                                                            n,
                                                            f.item,
                                                        )
                                                "
                                            >
                                                <button
                                                    type="button"
                                                    class="pointer-events-auto inline-flex items-center gap-1 rounded-full border bg-background px-2 py-px text-[11px] text-muted-foreground opacity-0 shadow-sm transition-opacity group-hover:opacity-100 hover:text-foreground focus-visible:opacity-100 data-[state=open]:opacity-100"
                                                    :aria-label="`Agregar una pausa después de ${f.titulo}`"
                                                    :data-test="`pausa-despues-${f.item}`"
                                                >
                                                    <Plus class="size-3" />
                                                    Pausa
                                                </button>
                                            </EditorDePausa>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </template>
                    </template>
                </tbody>
            </table>
            <p class="px-3 pt-3 text-xs text-muted-foreground">
                Desmarcá un tema para no escucharlo: es sólo para vos, a los
                demás no les cambia nada.
                <template v-if="playlist.editable">
                    Arrastrá la manija para cambiar el orden. Para dejar un
                    silencio entre dos temas, agregá una pausa. Para cortar un
                    tema en partes (y poner una pausa en el medio), usá la
                    tijera.
                    <template v-if="bloques.length">
                        Un bloque (un grupo insertado) se mueve entero desde la
                        manija de su nombre; «Desagrupar» lo deshace y deja sus
                        temas sueltos.
                    </template>
                </template>
                <span class="[@media(hover:none)]:hidden">
                    Para copiar temas o pausas a otra playlist, elegilos con un
                    clic (Ctrl o Shift para varios).
                </span>
                <span class="hidden [@media(hover:none)]:inline">
                    Para copiar temas o pausas a otra playlist, mantené apretado
                    uno para elegir varios.
                </span>
            </p>

            <BarraDeSeleccion
                v-if="enModo || seleccion.elegidas.size > 0"
                :filas="seleccion.enOrden()"
                :total="filas.length"
                de-una-playlist
                @salir="seleccion.salir"
                @todas="seleccion.elegirTodas"
            />
        </div>
    </div>

    <Dialog v-model:open="editarAbierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="guardar">
                <DialogHeader>
                    <DialogTitle>{{
                        playlist.esGrupo ? 'Editar grupo' : 'Editar playlist'
                    }}</DialogTitle>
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
