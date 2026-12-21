<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AudioLines,
    CircleCheck,
    Cloud,
    CloudUpload,
    Download,
    HardDriveDownload,
    Info,
    Loader2,
    Pause,
    Pencil,
    Play,
    RefreshCw,
    Smartphone,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AlbumController from '@/actions/App/Http/Controllers/AlbumController';
import AudioController from '@/actions/App/Http/Controllers/AudioController';
import PistaController from '@/actions/App/Http/Controllers/PistaController';
import Caratula from '@/components/Caratula.vue';
import EditarAlbum from '@/components/catalogo/EditarAlbum.vue';
import InformacionPista from '@/components/catalogo/InformacionPista.vue';
import BarraDeSeleccion from '@/components/catalogo/BarraDeSeleccion.vue';
import CirculoDeSeleccion from '@/components/catalogo/CirculoDeSeleccion.vue';
import HabilitarEnLugares from '@/components/lugares/HabilitarEnLugares.vue';
import AgregarAPlaylist from '@/components/playlists/AgregarAPlaylist.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { useImportarDeLaNube } from '@/composables/useImportarDeLaNube';
import { useOffline } from '@/composables/useOffline';
import { useReproductor } from '@/composables/useReproductor';
import { conMouse, useSeleccion } from '@/composables/useSeleccion';
import { useTraerDeLaNube } from '@/composables/useTraerDeLaNube';
import { duracion, duracionLarga } from '@/lib/formato';
import { inicio } from '@/routes';
import type { AlbumDetalle, FilaCancion, PistaDetalle } from '@/types/catalogo';
import type { LugaresDeItem } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

const props = defineProps<{
    album: AlbumDetalle;
    pistas: PistaDetalle[];
    lugares: LugaresDeItem;
}>();

/*
 * Un solo argumento a propósito: Inertia 3 trata una función de layout de un
 * parámetro como «props del layout a partir de las de la página»; con dos la
 * tomaría como función de render.
 */
defineOptions({
    layout: (props: { album: AlbumDetalle }) => ({
        breadcrumbs: [
            { title: 'Álbumes', href: inicio() },
            {
                title: props.album.titulo,
                href: AlbumController.show(props.album.id),
            },
        ],
    }),
});

const page = usePage();
// Traer, liberar, leer tags de la nube y descargar: del superadmin.
const esSuperadmin = computed(
    () => page.props.auth.user?.esSuperadmin ?? false,
);
// Editar y borrar el álbum y sus temas: también el admin de un Centro.
const esAdmin = computed(() => page.props.auth.user?.esAdmin ?? false);
// Guardar en el dispositivo: el editor o el admin del lugar donde está.
const puedeGuardar = computed(
    () => page.props.auth.user?.puedeGuardarSinConexion ?? false,
);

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

const borrarAlbum = async () => {
    const opciones = props.album.nube
        ? {
              titulo: `¿Quitar «${props.album.titulo}» de la biblioteca?`,
              mensaje: `Se borran las copias del servidor; en ${props.album.nube} queda intacto.`,
              accion: 'Quitar',
          }
        : {
              titulo: `¿Borrar «${props.album.titulo}» con sus ${props.pistas.length} pistas?`,
              mensaje: 'Se borran también los archivos y no hay vuelta atrás.',
              accion: 'Borrar',
          };

    if (await confirmar({ ...opciones, peligro: true })) {
        router.delete(AlbumController.destroy.url(props.album.id));
    }
};

/* ---------- Escuchar ---------- */

const {
    cancion: actual,
    sonando,
    reproducir,
    alternar,
    tocarFila,
    traidas,
} = useReproductor();

/** Lo que trajo el reproductor ya está en el servidor, aunque la página no se haya recargado. */
const enElServer = (p: PistaDetalle) => p.enServer || traidas.has(p.id);

/*
 * Cuando llegan pistas frescas del servidor, ellas mandan: si un admin liberó
 * una que el reproductor había traído, vuelve a estar sólo en la nube.
 */
watch(
    () => props.pistas,
    (pistas) => pistas.forEach((p) => !p.enServer && traidas.delete(p.id)),
);

/** Las pistas como las entiende la cola del reproductor. */
const cola = computed<FilaCancion[]>(() =>
    props.pistas.map((p) => ({
        id: p.id,
        titulo: p.titulo,
        interprete: p.interprete ?? props.album.interprete,
        numero: p.numero,
        disco: p.disco,
        anio: p.anio ?? props.album.anio,
        genero: p.genero ?? props.album.genero,
        duracion: p.duracion,
        enLaNube: p.enNube && !enElServer(p),
        album: {
            id: props.album.id,
            titulo: props.album.titulo,
            interprete: props.album.interprete,
            portada: props.album.portada,
        },
    })),
);

/*
 * En la compu: clic elige temas (Ctrl/Cmd y Shift para varios) y se arrastran
 * sobre una playlist. La carátula arrastra el álbum entero. En el celular,
 * mantener apretado un tema entra en el modo selección.
 */
const lista = ref<HTMLElement | null>(null);
const seleccion = useSeleccion(() => props.pistas, lista);
const enModo = seleccion.enModo;
const { empezar, terminar } = useArrastrarAPlaylist();
const arrastrable = conMouse();

const arrastrarPistas = (e: DragEvent, p: PistaDetalle) => {
    const filas = seleccion.alArrastrar(p);

    empezar(e, {
        pistas: filas.map((f) => f.id),
        titulos: filas.map((f) => f.titulo),
    });
};

const arrastrarAlbum = (e: DragEvent) =>
    empezar(e, { album: props.album.id, titulo: props.album.titulo });

/** El menú «Agregar a playlist» de una fila elegida lleva toda la selección. */
const paraAgregar = (p: PistaDetalle) => {
    const filas = seleccion.lasDe(p);

    return {
        pistas: filas.map((f) => f.id),
        que: filas.length === 1 ? p.titulo : `${filas.length} temas`,
    };
};

const suenaEsteAlbum = computed(
    () => actual.value?.album.id === props.album.id,
);
const esLaActual = (p: PistaDetalle) => actual.value?.id === p.id;

const reproducirDesde = (i: number) => {
    if (esLaActual(props.pistas[i])) {
        alternar();

        return;
    }

    reproducir(cola.value, i);
};

const reproducirAlbum = () =>
    suenaEsteAlbum.value ? alternar() : reproducir(cola.value, 0);

/* ---------- En este dispositivo (editor o admin del lugar) ---------- */

const offline = useOffline();
const { guardadas, progreso: progresoOffline, enCurso } = offline;

onMounted(() => {
    if (puedeGuardar.value) {
        void offline.revisar();
    }
});

const enElDispositivo = computed(
    () => props.pistas.filter((p) => guardadas.value.has(p.id)).length,
);
const todoEnElDispositivo = computed(
    () =>
        props.pistas.length > 0 &&
        enElDispositivo.value === props.pistas.length,
);
const guardando = computed(() => enCurso[props.album.id]);

/** El porcentaje de la pista que se está bajando ahora, para el botón. */
const avanceDeLaActual = computed(() => {
    const id = props.pistas.find((p) =>
        (progresoOffline[p.id] ?? '').endsWith('%'),
    )?.id;

    return id === undefined ? '' : progresoOffline[id];
});

/**
 * Lo que está sólo en la nube se trae a una copia temporal, el dispositivo la
 * baja y el servidor la borra: no queda en el servidor.
 */
const guardarEnElDispositivo = async () => {
    const fallidas = await offline.guardarAlbum(cola.value);

    if (fallidas) {
        toast.error(
            `No se pudieron guardar ${fallidas} ${fallidas === 1 ? 'pista' : 'pistas'}. Probá de nuevo.`,
        );
    } else {
        toast.success(
            `«${props.album.titulo}» quedó guardado en este dispositivo.`,
        );
    }
};

const quitarDelDispositivo = async () => {
    await Promise.all(props.pistas.map((p) => offline.borrar(p.id)));
    toast.success(`Se quitó «${props.album.titulo}» de este dispositivo.`);
};

/* ---------- La nube ---------- */

const soloEnLaNube = computed(() =>
    props.pistas.filter((p) => p.enNube && !enElServer(p)),
);
const enElServerConCopia = computed(() =>
    props.pistas.filter((p) => p.enNube && enElServer(p)),
);

const {
    estados: estadosDeTraer,
    traer,
    traerTemporal,
    borrarTemporal,
} = useTraerDeLaNube();
const trayendo = ref(false);
const avanceDeTraer = ref(0);

/** Trae al servidor, de a una, todas las pistas que están sólo en la nube. */
const traerAlServidor = async () => {
    trayendo.value = true;
    avanceDeTraer.value = 0;

    for (const p of soloEnLaNube.value) {
        await traer(p.id);
        avanceDeTraer.value++;
    }

    trayendo.value = false;
    router.reload({ only: ['pistas'] });
};

/* ---------- Descargas (sólo admins) ---------- */

const preparandoZip = ref(false);
const avanceDelZip = ref(0);
const errorDelZip = ref('');

/**
 * Lo que está sólo en la nube se trae a copias temporales, de a una; después
 * se baja el ZIP, y el servidor las borra apenas lo armó.
 */
const descargarAlbum = async () => {
    errorDelZip.value = '';
    preparandoZip.value = true;
    avanceDelZip.value = 0;

    let fallidas = 0;

    for (const p of soloEnLaNube.value) {
        if (!(await traerTemporal(p.id))) {
            fallidas++;
        }

        avanceDelZip.value++;
    }

    preparandoZip.value = false;

    if (fallidas) {
        errorDelZip.value = `No se pudieron traer ${fallidas} pistas de la nube. Probá de nuevo en un rato.`;

        // Sin ZIP, las copias que sí se prepararon no sirven: que no queden.
        await Promise.all(soloEnLaNube.value.map((p) => borrarTemporal(p.id)));

        return;
    }

    window.location.href = AudioController.descargarAlbum.url(props.album.id);
};

const liberar = async () => {
    if (
        await confirmar({
            titulo: `¿Liberar del servidor las ${enElServerConCopia.value.length} pistas de este álbum?`,
            mensaje:
                'Siguen en la nube y en la biblioteca; se vuelven a traer cuando alguien las escuche.',
            accion: 'Liberar',
        })
    ) {
        router.post(
            AlbumController.liberar.url(props.album.id),
            {},
            { preserveScroll: true },
        );
    }
};

const { leerPendientes } = useImportarDeLaNube();
const leyendo = ref(false);

/** Termina de leer los tags que quedaron pendientes de una importación cortada. */
const leerTags = async () => {
    leyendo.value = true;

    try {
        await leerPendientes(
            props.album.id,
            props.pistas.filter((p) => !p.leida).map((p) => p.id),
        );
    } finally {
        leyendo.value = false;
        router.reload();
    }
};

const borrarPista = async (p: PistaDetalle) => {
    if (
        await confirmar({
            titulo: `¿Borrar «${p.titulo}»?`,
            mensaje: 'Se borra también el archivo.',
            accion: 'Borrar',
            peligro: true,
        })
    ) {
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
            <div
                class="w-48 shrink-0 self-center sm:self-auto md:w-56"
                :class="{ 'cursor-grab active:cursor-grabbing': arrastrable }"
                :draggable="arrastrable && pistas.length > 0"
                :title="
                    arrastrable && pistas.length
                        ? 'Arrastrala sobre una playlist para agregar el álbum'
                        : undefined
                "
                data-test="caratula-album"
                @dragstart="arrastrarAlbum"
                @dragend="terminar"
            >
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
                <p
                    v-if="album.nube"
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <Cloud class="size-3.5" />
                    En {{ album.nube }} ·
                    {{ pistas.length - soloEnLaNube.length }} de
                    {{ pistas.length }} en el servidor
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

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <Button
                        v-if="pistas.length"
                        size="sm"
                        data-test="reproducir-album"
                        @click="reproducirAlbum"
                    >
                        <Pause
                            v-if="suenaEsteAlbum && sonando"
                            class="size-4 fill-current"
                        />
                        <Play v-else class="size-4 fill-current" />
                        {{ suenaEsteAlbum && sonando ? 'Pausa' : 'Reproducir' }}
                    </Button>
                    <AgregarAPlaylist
                        v-if="pistas.length"
                        :pistas="pistas.map((p) => p.id)"
                        :que="`el álbum ${album.titulo}`"
                        con-texto
                    />
                    <HabilitarEnLugares
                        v-if="lugares.puedeHabilitar"
                        tipo="album"
                        :id="album.id"
                        :lugares="lugares"
                    />
                    <template v-if="esAdmin || puedeGuardar">
                        <Badge
                            v-if="esAdmin && album.revisar"
                            variant="outline"
                        >
                            Le faltaban tags: revisalo
                        </Badge>
                        <Button
                            v-if="esAdmin"
                            size="sm"
                            variant="outline"
                            @click="editarAbierto = true"
                        >
                            <Pencil class="size-4" />
                            Editar
                        </Button>
                        <Button
                            v-if="esSuperadmin && soloEnLaNube.length"
                            size="sm"
                            variant="outline"
                            :disabled="trayendo"
                            @click="traerAlServidor"
                        >
                            <Loader2
                                v-if="trayendo"
                                class="size-4 animate-spin"
                            />
                            <HardDriveDownload v-else class="size-4" />
                            <template v-if="trayendo">
                                Trayendo {{ avanceDeTraer }} de
                                {{ soloEnLaNube.length }}…
                            </template>
                            <template v-else>Traer al servidor</template>
                        </Button>
                        <Button
                            v-if="esSuperadmin"
                            size="sm"
                            variant="outline"
                            :disabled="preparandoZip || trayendo"
                            @click="descargarAlbum"
                        >
                            <Loader2
                                v-if="preparandoZip"
                                class="size-4 animate-spin"
                            />
                            <Download v-else class="size-4" />
                            <template v-if="preparandoZip">
                                Preparando {{ avanceDelZip }} de
                                {{ soloEnLaNube.length }}…
                            </template>
                            <template v-else>Descargar álbum (ZIP)</template>
                        </Button>
                        <template v-if="puedeGuardar">
                            <Button
                                v-if="guardando"
                                size="sm"
                                variant="outline"
                                disabled
                            >
                                <Loader2 class="size-4 animate-spin" />
                                Guardando {{ guardando.hechas + 1 }} de
                                {{ guardando.total }}… {{ avanceDeLaActual }}
                            </Button>
                            <Button
                                v-else-if="todoEnElDispositivo"
                                size="sm"
                                variant="outline"
                                title="Quitar de este dispositivo"
                                data-test="quitar-del-dispositivo"
                                @click="quitarDelDispositivo"
                            >
                                <CircleCheck class="size-4" />
                                En este dispositivo · Quitar
                            </Button>
                            <Button
                                v-else
                                size="sm"
                                variant="outline"
                                :disabled="trayendo || preparandoZip"
                                data-test="guardar-en-el-dispositivo"
                                @click="guardarEnElDispositivo"
                            >
                                <Smartphone class="size-4" />
                                Guardar en el dispositivo
                                <template v-if="enElDispositivo">
                                    ({{ enElDispositivo }} de
                                    {{ pistas.length }})
                                </template>
                            </Button>
                        </template>
                        <Button
                            v-if="
                                esSuperadmin &&
                                enElServerConCopia.length &&
                                !trayendo
                            "
                            size="sm"
                            variant="outline"
                            @click="liberar"
                        >
                            <CloudUpload class="size-4" />
                            Liberar del servidor
                        </Button>
                        <Button
                            v-if="esSuperadmin && album.sinLeer"
                            size="sm"
                            variant="outline"
                            :disabled="leyendo"
                            @click="leerTags"
                        >
                            <RefreshCw
                                class="size-4"
                                :class="{ 'animate-spin': leyendo }"
                            />
                            Leer tags ({{ album.sinLeer }} pendientes)
                        </Button>
                        <Button
                            v-if="esAdmin"
                            size="sm"
                            variant="ghost"
                            class="text-destructive hover:text-destructive"
                            @click="borrarAlbum"
                        >
                            <Trash2 class="size-4" />
                            {{
                                album.nube
                                    ? 'Quitar de la biblioteca'
                                    : 'Borrar álbum'
                            }}
                        </Button>
                    </template>
                </div>
                <p v-if="errorDelZip" class="text-sm text-destructive">
                    {{ errorDelZip }}
                </p>
            </div>
        </header>

        <ol ref="lista" class="divide-y rounded-md border" data-test="pistas">
            <li
                v-for="(p, i) in pistas"
                :key="p.id"
                class="group flex items-center gap-3 px-3 py-2 text-sm select-none [-webkit-touch-callout:none] hover:bg-muted/50"
                :class="{
                    'bg-primary/20 hover:bg-primary/25': seleccion.estaElegida(
                        p.id,
                    ),
                    'bg-muted/60':
                        esLaActual(p) && !seleccion.estaElegida(p.id),
                    'font-medium': esLaActual(p),
                }"
                :aria-current="esLaActual(p) ? 'true' : undefined"
                :aria-selected="seleccion.estaElegida(p.id)"
                :draggable="arrastrable"
                :data-test="`pista-${p.id}`"
                @click="
                    seleccion.clic($event, p) ||
                    tocarFila($event, () => reproducirDesde(i))
                "
                @pointerdown="seleccion.alApretar($event, p)"
                @contextmenu="seleccion.alMenu"
                @dblclick="tocarFila($event, () => reproducirDesde(i))"
                @dragstart="arrastrarPistas($event, p)"
                @dragend="terminar"
            >
                <span
                    v-if="enModo"
                    class="flex h-6 w-8 shrink-0 items-center justify-end"
                >
                    <CirculoDeSeleccion
                        :elegida="seleccion.estaElegida(p.id)"
                    />
                </span>
                <!-- El número; al pasar el mouse, play. Doble clic en la fila también. -->
                <button
                    v-else
                    type="button"
                    class="flex h-6 w-8 shrink-0 items-center justify-end rounded tabular-nums"
                    :aria-label="
                        esLaActual(p) && sonando
                            ? `Pausar ${p.titulo}`
                            : `Reproducir ${p.titulo}`
                    "
                    @click="reproducirDesde(i)"
                >
                    <AudioLines
                        v-if="esLaActual(p) && sonando"
                        class="size-4 group-hover:hidden"
                    />
                    <span
                        v-else
                        class="text-muted-foreground group-hover:hidden"
                        :class="{ 'text-primary': esLaActual(p) }"
                    >
                        <template v-if="variosDiscos"
                            >{{ p.disco ?? 1 }}-</template
                        >{{ p.numero ?? '·' }}
                    </span>
                    <Pause
                        v-if="esLaActual(p) && sonando"
                        class="hidden size-3.5 fill-current group-hover:block"
                    />
                    <Play
                        v-else
                        class="hidden size-3.5 fill-current group-hover:block"
                    />
                </button>

                <div class="min-w-0 flex-1">
                    <p class="truncate">{{ p.titulo }}</p>
                    <p
                        v-if="p.interprete && p.interprete !== album.interprete"
                        class="truncate text-xs text-muted-foreground"
                    >
                        {{ p.interprete }}
                    </p>
                </div>

                <span
                    v-if="puedeGuardar && progresoOffline[p.id]"
                    class="shrink-0 text-xs text-muted-foreground"
                    >{{ progresoOffline[p.id] }}</span
                >
                <CircleCheck
                    v-else-if="puedeGuardar && guardadas.has(p.id)"
                    class="size-4 shrink-0 text-emerald-500"
                    aria-label="Guardada en este dispositivo"
                />
                <Loader2
                    v-if="estadosDeTraer[p.id] === 'trayendo'"
                    class="size-4 shrink-0 animate-spin text-primary"
                    aria-label="Trayendo de la nube"
                />
                <Cloud
                    v-else-if="p.enNube && !enElServer(p)"
                    class="size-4 shrink-0"
                    :class="
                        estadosDeTraer[p.id] === 'error'
                            ? 'text-destructive'
                            : 'text-muted-foreground/60'
                    "
                    :aria-label="
                        estadosDeTraer[p.id] === 'error'
                            ? 'No se pudo traer de la nube'
                            : 'Está en la nube: se trae al escucharla'
                    "
                />

                <span class="shrink-0 text-muted-foreground tabular-nums">
                    {{ duracion(p.duracion) }}
                </span>

                <div class="flex shrink-0 items-center">
                    <AgregarAPlaylist v-bind="paraAgregar(p)" />
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-8"
                        :aria-label="`Información de ${p.titulo}`"
                        @click="verInformacion(p)"
                    >
                        <Info class="size-4" />
                    </Button>
                    <!--
                        Descargar y borrar, desde sm: en el celular le comen
                        el lugar al título, y son tareas de admin de la compu.
                    -->
                    <Button
                        v-if="esSuperadmin"
                        size="icon"
                        variant="ghost"
                        class="hidden size-8 sm:inline-flex"
                        as-child
                    >
                        <!--
                            Un <a> común y no una visita de Inertia: es una
                            descarga. Si la pista está sólo en la nube, el
                            servidor la trae, la manda y la borra.
                        -->
                        <a
                            :href="AudioController.descargar.url(p.id)"
                            :aria-label="`Descargar ${p.titulo}`"
                            :title="`Descargar ${p.titulo}`"
                        >
                            <Download class="size-4" />
                        </a>
                    </Button>
                    <Button
                        v-if="esAdmin"
                        size="icon"
                        variant="ghost"
                        class="hidden size-8 text-muted-foreground hover:text-destructive sm:inline-flex"
                        :aria-label="`Borrar ${p.titulo}`"
                        @click="borrarPista(p)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </li>
        </ol>

        <p
            v-if="pistas.length > 1 && !enModo"
            class="hidden text-xs text-muted-foreground [@media(hover:none)]:block"
        >
            Mantené apretada una canción para elegir varias.
        </p>

        <BarraDeSeleccion
            v-if="enModo"
            :filas="seleccion.enOrden()"
            :total="pistas.length"
            @salir="seleccion.salir"
            @todas="seleccion.elegirTodas"
        />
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
