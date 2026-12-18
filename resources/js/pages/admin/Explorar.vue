<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronRight,
    CircleAlert,
    CircleCheck,
    Folder,
    Loader2,
    Music,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useImportarDeLaNube } from '@/composables/useImportarDeLaNube';
import { show as verAlbum } from '@/routes/albums';

type Carpeta = {
    nombre: string;
    ruta: string;
    album: { id: number; titulo: string } | null;
};

const props = defineProps<{
    fuente: { id: number; nombre: string };
    ruta: string;
    subcarpetas: Carpeta[];
    mp3: number;
    esteAlbum: { id: number; titulo: string } | null;
    error: string | null;
}>();

defineOptions({
    layout: (props: { fuente: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Nube', href: NubeController.index() },
            {
                title: props.fuente.nombre,
                href: NubeController.explorar(props.fuente.id),
            },
        ],
    }),
});

const { tareas, trabajando, importar } = useImportarDeLaNube();

/** Las migas de la carpeta actual, para subir de nivel. */
const migas = computed(() => {
    const partes = props.ruta ? props.ruta.split('/') : [];

    return partes.map((nombre, i) => ({
        nombre,
        ruta: partes.slice(0, i + 1).join('/'),
    }));
});

const irA = (ruta: string) =>
    NubeController.explorar(props.fuente.id, { query: ruta ? { ruta } : {} });

const elegidas = ref<string[]>([]);
watch(
    () => props.ruta,
    () => (elegidas.value = []),
);

const alternar = (c: Carpeta, si: boolean | 'indeterminate') => {
    elegidas.value = si
        ? [...elegidas.value, c.ruta]
        : elegidas.value.filter((r) => r !== c.ruta);
};

const sinImportar = computed(() => props.subcarpetas.filter((c) => !c.album));

const todasElegidas = computed(
    () =>
        sinImportar.value.length > 0 &&
        sinImportar.value.every((c) => elegidas.value.includes(c.ruta)),
);

const elegirTodas = (si: boolean | 'indeterminate') => {
    elegidas.value = si ? sinImportar.value.map((c) => c.ruta) : [];
};

const nombreDeEstaCarpeta = computed(
    () => migas.value.at(-1)?.nombre ?? props.fuente.nombre,
);

const importarEsta = () =>
    void importar(props.fuente.id, [
        { ruta: props.ruta, nombre: nombreDeEstaCarpeta.value },
    ]).then(refrescar);

const importarElegidas = () => {
    const carpetas = props.subcarpetas
        .filter((c) => elegidas.value.includes(c.ruta))
        .map((c) => ({ ruta: c.ruta, nombre: c.nombre }));

    elegidas.value = [];
    void importar(props.fuente.id, carpetas).then(refrescar);
};

// Al terminar, que las carpetas recién importadas aparezcan marcadas.
const refrescar = () => router.reload({ only: ['subcarpetas', 'esteAlbum'] });

// Irse en medio de una importación la corta: se avisa.
const avisarAntesDeSalir = (e: BeforeUnloadEvent) => {
    if (trabajando.value) {
        e.preventDefault();
    }
};

window.addEventListener('beforeunload', avisarAntesDeSalir);
onBeforeUnmount(() =>
    window.removeEventListener('beforeunload', avisarAntesDeSalir),
);
</script>

<template>
    <Head :title="`Explorar ${fuente.nombre}`" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <nav
            class="flex flex-wrap items-center gap-1 text-sm"
            aria-label="Carpeta actual"
        >
            <Link
                :href="irA('')"
                class="rounded px-1.5 py-0.5 hover:bg-muted"
                :class="{ 'font-medium': !ruta }"
            >
                {{ fuente.nombre }}
            </Link>
            <template v-for="m in migas" :key="m.ruta">
                <ChevronRight class="size-4 text-muted-foreground" />
                <Link
                    :href="irA(m.ruta)"
                    class="rounded px-1.5 py-0.5 hover:bg-muted"
                    :class="{ 'font-medium': m.ruta === ruta }"
                >
                    {{ m.nombre }}
                </Link>
            </template>
        </nav>

        <p
            v-if="error"
            class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
        >
            No se pudo leer la carpeta: {{ error }}
        </p>

        <!-- La carpeta actual tiene MP3: es un CD. -->
        <section
            v-if="mp3"
            class="flex flex-wrap items-center gap-4 rounded-md border bg-muted/30 p-4"
        >
            <Music class="size-6 text-muted-foreground" />
            <div class="min-w-0 flex-1">
                <p class="font-medium">{{ nombreDeEstaCarpeta }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ mp3 }} {{ mp3 === 1 ? 'MP3' : 'MP3' }} en esta carpeta
                    <template v-if="esteAlbum">
                        · ya está en la biblioteca como
                        <Link
                            :href="verAlbum(esteAlbum.id)"
                            class="underline underline-offset-2"
                            >{{ esteAlbum.titulo }}</Link
                        >
                    </template>
                </p>
            </div>
            <Button :disabled="trabajando" @click="importarEsta">
                {{
                    esteAlbum
                        ? 'Buscar pistas nuevas'
                        : 'Agregar a la biblioteca'
                }}
            </Button>
        </section>

        <section v-if="subcarpetas.length" class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label
                    v-if="sinImportar.length"
                    class="flex items-center gap-2 text-sm"
                >
                    <Checkbox
                        :model-value="todasElegidas"
                        @update:model-value="elegirTodas"
                    />
                    Elegir todas las que faltan
                </label>
                <span v-else class="text-sm text-muted-foreground">
                    Todas las carpetas de acá ya están en la biblioteca.
                </span>

                <Button
                    v-if="elegidas.length"
                    size="sm"
                    :disabled="trabajando"
                    @click="importarElegidas"
                >
                    Agregar {{ elegidas.length }}
                    {{ elegidas.length === 1 ? 'carpeta' : 'carpetas' }}
                </Button>
            </div>

            <ul class="divide-y rounded-md border">
                <li
                    v-for="c in subcarpetas"
                    :key="c.ruta"
                    class="flex items-center gap-3 px-3 py-2"
                >
                    <Checkbox
                        v-if="!c.album"
                        :model-value="elegidas.includes(c.ruta)"
                        :aria-label="`Elegir ${c.nombre}`"
                        @update:model-value="(v) => alternar(c, v)"
                    />
                    <CircleCheck v-else class="size-4 text-green-600" />

                    <Link
                        :href="irA(c.ruta)"
                        class="flex min-w-0 flex-1 items-center gap-2 hover:underline"
                    >
                        <Folder class="size-4 shrink-0 text-muted-foreground" />
                        <span class="truncate">{{ c.nombre }}</span>
                    </Link>

                    <Badge v-if="c.album" variant="secondary" as-child>
                        <Link :href="verAlbum(c.album.id)"
                            >En la biblioteca</Link
                        >
                    </Badge>
                </li>
            </ul>
        </section>

        <p
            v-else-if="!error && !mp3"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Esta carpeta está vacía.
        </p>

        <section v-if="tareas.length" class="space-y-2">
            <h2 class="text-sm font-medium">Importación</h2>
            <ul class="divide-y rounded-md border">
                <li
                    v-for="t in tareas"
                    :key="t.carpeta"
                    class="flex items-center gap-3 px-3 py-2 text-sm"
                >
                    <Loader2
                        v-if="
                            t.estado === 'registrando' || t.estado === 'leyendo'
                        "
                        class="size-4 shrink-0 animate-spin text-primary"
                    />
                    <CircleCheck
                        v-else-if="t.estado === 'listo'"
                        class="size-4 shrink-0 text-green-600"
                    />
                    <CircleAlert
                        v-else-if="t.estado === 'error'"
                        class="size-4 shrink-0 text-destructive"
                    />
                    <Folder
                        v-else
                        class="size-4 shrink-0 text-muted-foreground"
                    />

                    <div class="min-w-0 flex-1">
                        <p class="truncate">
                            <Link
                                v-if="t.album && t.estado === 'listo'"
                                :href="verAlbum(t.album.id)"
                                class="hover:underline"
                                >{{ t.album.titulo }}</Link
                            >
                            <template v-else>{{
                                t.album?.titulo ?? t.nombre
                            }}</template>
                        </p>
                        <p
                            class="truncate text-xs"
                            :class="
                                t.estado === 'error'
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            <template v-if="t.estado === 'leyendo'">
                                Leyendo tags: {{ t.leidas }} de {{ t.total }}
                            </template>
                            <template v-else>{{ t.mensaje }}</template>
                        </p>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
