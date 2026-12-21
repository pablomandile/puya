<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CopyCheck,
    Loader2,
    Music,
    Upload,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import { Button } from '@/components/ui/button';
import { tamanio, uuid } from '@/lib/formato';
import { show as verAlbum } from '@/routes/albums';
import { confirmar } from '@/composables/useConfirmar';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Subir CD', href: SubirController.index() }],
    },
});

const props = defineProps<{
    tamanioMaximoMb: number;
}>();

type Estado = 'esperando' | 'subiendo' | 'agregada' | 'repetida' | 'error';

type Item = {
    id: string;
    archivo: File;
    /** La tanda en la que se arrastró: junta las pistas de un compilado. */
    lote: string;
    estado: Estado;
    progreso: number;
    mensaje: string;
    album: { id: number; titulo: string; interprete: string | null } | null;
};

const items = ref<Item[]>([]);
const arrastrando = ref(false);
const input = ref<HTMLInputElement | null>(null);
const trabajando = ref(false);

const pendientes = computed(
    () => items.value.filter((i) => i.estado === 'esperando').length,
);
const terminados = computed(
    () =>
        items.value.filter((i) =>
            ['agregada', 'repetida', 'error'].includes(i.estado),
        ).length,
);
const conError = computed(() =>
    items.value.filter((i) => i.estado === 'error'),
);

/** Los álbumes que tocó esta subida, para ir a revisarlos. */
const albumes = computed(() => {
    const vistos = new Map<number, NonNullable<Item['album']>>();

    for (const i of items.value) {
        if (i.album) {
            vistos.set(i.album.id, i.album);
        }
    }

    return [...vistos.values()];
});

const esMp3 = (f: File) => /\.mp3$/i.test(f.name);

/**
 * Cada vez que se arrastra una tanda es un «lote»: es lo que permite juntar
 * las pistas de un compilado, que no comparten intérprete.
 */
const agregar = (archivos: FileList | File[]) => {
    const lista = Array.from(archivos).sort((a, b) =>
        a.name.localeCompare(b.name, 'es', { numeric: true }),
    );
    const lote = uuid();
    const maximo = props.tamanioMaximoMb * 1024 * 1024;

    for (const archivo of lista) {
        const valido = esMp3(archivo) && archivo.size <= maximo;

        items.value.push({
            id: `${lote}-${archivo.name}-${archivo.size}`,
            archivo,
            estado: valido ? 'esperando' : 'error',
            progreso: 0,
            mensaje: !esMp3(archivo)
                ? 'No es un .mp3'
                : valido
                  ? ''
                  : `Pesa más de ${props.tamanioMaximoMb} MB`,
            album: null,
            lote,
        });
    }

    void procesar();
};

const leerCookie = (nombre: string) =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith(`${nombre}=`))
            ?.split('=')[1] ?? '',
    );

/**
 * Una request por archivo y de a uno por vez: el hosting limita el tamaño de
 * cada subida, y en serie la barra de progreso dice la verdad.
 */
const subirUno = (item: Item) =>
    new Promise<void>((listo) => {
        const datos = new FormData();
        datos.append('archivo', item.archivo);
        datos.append('lote', item.lote);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', SubirController.store.url());
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-XSRF-TOKEN', leerCookie('XSRF-TOKEN'));

        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) {
                item.progreso = Math.round((e.loaded / e.total) * 100);
            }
        };

        xhr.onload = () => {
            let cuerpo: Record<string, any> = {};

            try {
                cuerpo = JSON.parse(xhr.responseText);
            } catch {
                // Un 413 o un 500 del server no viene en JSON.
            }

            if (xhr.status === 201 || xhr.status === 200) {
                item.estado =
                    cuerpo.estado === 'repetida' ? 'repetida' : 'agregada';
                item.mensaje =
                    item.estado === 'repetida'
                        ? 'Ya estaba en el álbum'
                        : (cuerpo.pista?.titulo ?? '');
                item.album = cuerpo.album ?? null;
            } else {
                item.estado = 'error';
                item.mensaje =
                    cuerpo.errors?.archivo?.[0] ??
                    (xhr.status === 413
                        ? 'El servidor rechazó el archivo por tamaño'
                        : xhr.status === 419
                          ? 'La sesión venció: recargá la página'
                          : `Error del servidor (${xhr.status})`);
            }

            listo();
        };

        xhr.onerror = () => {
            item.estado = 'error';
            item.mensaje = 'Se cortó la conexión';
            listo();
        };

        item.estado = 'subiendo';
        xhr.send(datos);
    });

const procesar = async () => {
    if (trabajando.value) {
        return;
    }

    trabajando.value = true;

    let siguiente: Item | undefined;

    while ((siguiente = items.value.find((i) => i.estado === 'esperando'))) {
        await subirUno(siguiente);
    }

    trabajando.value = false;
};

const reintentar = () => {
    for (const i of conError.value) {
        if (esMp3(i.archivo)) {
            i.estado = 'esperando';
            i.progreso = 0;
            i.mensaje = '';
        }
    }

    void procesar();
};

const limpiar = () => {
    items.value = items.value.filter((i) =>
        ['esperando', 'subiendo'].includes(i.estado),
    );
};

const alSoltar = (e: DragEvent) => {
    arrastrando.value = false;

    if (e.dataTransfer?.files.length) {
        agregar(e.dataTransfer.files);
    }
};

const alElegir = (e: Event) => {
    const objetivo = e.target as HTMLInputElement;

    if (objetivo.files?.length) {
        agregar(objetivo.files);
    }

    objetivo.value = '';
};

// Irse en medio de una subida la corta: se avisa.
const avisarAntesDeSalir = (e: BeforeUnloadEvent) => {
    if (trabajando.value) {
        e.preventDefault();
    }
};

window.addEventListener('beforeunload', avisarAntesDeSalir);

/*
 * Irse a otra página de la app a mitad de la subida: se frena la visita, se
 * pregunta con el modal y, si dice que sí, se repite la misma visita.
 */
let salirIgual = false;

const quitarAvisoDeNavegacion = router.on('before', (e) => {
    if (!trabajando.value || salirIgual) {
        return;
    }

    e.preventDefault();
    const visita = e.detail.visit;

    void confirmar({
        titulo: '¿Salir igual?',
        mensaje:
            'Todavía se están subiendo archivos: los que falten no se suben.',
        accion: 'Salir',
        peligro: true,
    }).then((ok) => {
        if (ok) {
            salirIgual = true;
            router.visit(visita.url, {
                method: visita.method,
                data: visita.data,
            });
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', avisarAntesDeSalir);
    quitarAvisoDeNavegacion();
});
</script>

<template>
    <Head title="Subir CD" />

    <div class="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Subir CD</h1>
            <p class="text-sm text-muted-foreground">
                Arrastrá todos los MP3 de un CD. Se agrupan en álbumes por sus
                tags (álbum e intérprete) y la carátula sale de la que traigan
                adentro.
            </p>
        </div>

        <button
            type="button"
            class="flex w-full flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed p-10 text-center transition-colors"
            :class="
                arrastrando
                    ? 'border-primary bg-primary/5'
                    : 'border-border hover:border-primary/50 hover:bg-muted/50'
            "
            data-test="zona-de-subida"
            @click="input?.click()"
            @dragover.prevent="arrastrando = true"
            @dragleave.prevent="arrastrando = false"
            @drop.prevent="alSoltar"
        >
            <Upload class="size-8 text-muted-foreground" />
            <span class="font-medium">Soltá los MP3 acá</span>
            <span class="text-sm text-muted-foreground">
                o hacé clic para elegirlos (hasta {{ tamanioMaximoMb }} MB cada
                uno)
            </span>
        </button>
        <input
            ref="input"
            type="file"
            accept=".mp3,audio/mpeg"
            multiple
            class="hidden"
            @change="alElegir"
        />

        <section v-if="items.length" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-muted-foreground">
                    {{ terminados }} de {{ items.length }}
                    <template v-if="pendientes">
                        · faltan {{ pendientes }}</template
                    >
                </p>
                <div class="flex gap-2">
                    <Button
                        v-if="conError.length && !trabajando"
                        size="sm"
                        variant="outline"
                        @click="reintentar"
                    >
                        Reintentar los que fallaron
                    </Button>
                    <Button
                        v-if="!trabajando"
                        size="sm"
                        variant="ghost"
                        @click="limpiar"
                    >
                        Limpiar la lista
                    </Button>
                </div>
            </div>

            <ul class="divide-y rounded-md border">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex items-center gap-3 px-3 py-2 text-sm"
                >
                    <Loader2
                        v-if="item.estado === 'subiendo'"
                        class="size-4 shrink-0 animate-spin text-primary"
                    />
                    <CircleCheck
                        v-else-if="item.estado === 'agregada'"
                        class="size-4 shrink-0 text-green-600"
                    />
                    <CopyCheck
                        v-else-if="item.estado === 'repetida'"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <CircleAlert
                        v-else-if="item.estado === 'error'"
                        class="size-4 shrink-0 text-destructive"
                    />
                    <Music
                        v-else
                        class="size-4 shrink-0 text-muted-foreground"
                    />

                    <div class="min-w-0 flex-1">
                        <p class="truncate">{{ item.archivo.name }}</p>
                        <p
                            v-if="item.mensaje"
                            class="truncate text-xs"
                            :class="
                                item.estado === 'error'
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ item.mensaje }}
                        </p>
                        <div
                            v-if="item.estado === 'subiendo'"
                            class="mt-1 h-1 overflow-hidden rounded bg-muted"
                        >
                            <div
                                class="h-full bg-primary transition-[width]"
                                :style="{ width: `${item.progreso}%` }"
                            />
                        </div>
                    </div>

                    <span class="shrink-0 text-xs text-muted-foreground">
                        {{ tamanio(item.archivo.size) }}
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="albumes.length && !trabajando" class="space-y-2">
            <h2 class="text-sm font-medium">Álbumes de esta subida</h2>
            <ul class="flex flex-wrap gap-2">
                <li v-for="a in albumes" :key="a.id">
                    <Button variant="secondary" size="sm" as-child>
                        <Link :href="verAlbum(a.id)">
                            {{ a.titulo }}
                            <span
                                v-if="a.interprete"
                                class="text-muted-foreground"
                                >· {{ a.interprete }}</span
                            >
                        </Link>
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
