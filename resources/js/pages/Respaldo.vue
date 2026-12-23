<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileJson, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import RespaldoController from '@/actions/App/Http/Controllers/RespaldoController';
import InputError from '@/components/InputError.vue';
import ElegirDelArchivo from '@/components/respaldo/ElegirDelArchivo.vue';
import type { Elegidos } from '@/components/respaldo/ElegirDelArchivo.vue';
import { Button } from '@/components/ui/button';
import { filasDelArchivo, leerArchivo } from '@/lib/respaldo';
import type { ArchivoDePuya } from '@/lib/respaldo';

/**
 * Exportar e importar: lo de cada uno a un archivo, y de vuelta como copias
 * propias y privadas. Los backups de toda la app están en Administración.
 */
const props = defineProps<{
    mio: {
        carpetas: number;
        playlists: number;
        grupos: number;
        scripts: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Exportar e importar', href: RespaldoController.index() },
        ],
    },
});

const cuanto = (n: number, uno: string, varios: string) =>
    n === 1 ? `1 ${uno}` : `${n} ${varios}`;

const tieneAlgo = computed(
    () =>
        props.mio.carpetas +
            props.mio.playlists +
            props.mio.grupos +
            props.mio.scripts >
        0,
);

const resumen = computed(() => {
    const partes = [
        cuanto(props.mio.carpetas, 'carpeta', 'carpetas'),
        cuanto(props.mio.playlists, 'playlist', 'playlists'),
        cuanto(props.mio.grupos, 'grupo', 'grupos'),
        cuanto(props.mio.scripts, 'script', 'scripts'),
    ];
    const ultima = partes.pop();

    return `${partes.join(', ')} y ${ultima}`;
});

// Importar: el navegador lee el archivo para mostrar lo que trae; el servidor lo valida y lo carga.
const input = ref<HTMLInputElement | null>(null);
const archivo = ref<File | null>(null);
const contenido = ref<ArchivoDePuya | null>(null);
const elegidos = ref<Elegidos>({ carpetas: [], playlists: [], scripts: [] });
const error = ref('');
const importando = ref(false);

const filas = computed(() =>
    contenido.value ? filasDelArchivo(contenido.value) : null,
);
const cuantosElegidos = computed(
    () =>
        elegidos.value.carpetas.length +
        elegidos.value.playlists.length +
        elegidos.value.scripts.length,
);

const olvidar = () => {
    archivo.value = null;
    contenido.value = null;
    elegidos.value = { carpetas: [], playlists: [], scripts: [] };

    if (input.value) {
        input.value.value = '';
    }
};

const alElegirArchivo = async (e: Event) => {
    const elegido = (e.target as HTMLInputElement).files?.[0];
    error.value = '';

    if (!elegido) {
        return;
    }

    if (elegido.size > 5 * 1024 * 1024) {
        olvidar();
        error.value = 'El archivo es demasiado grande (hasta 5 MB).';

        return;
    }

    const leido = leerArchivo(await elegido.text());

    if (!leido) {
        olvidar();
        error.value = 'No es un archivo de Puya.';

        return;
    }

    archivo.value = elegido;
    contenido.value = leido;
    elegidos.value = {
        carpetas: leido.carpetas.map((c) => c.id),
        playlists: leido.playlists.map((p) => p.id),
        scripts: leido.scripts.map((s) => s.id),
    };
};

const importar = () => {
    if (!archivo.value || !cuantosElegidos.value) {
        return;
    }

    router.post(
        RespaldoController.importar.url(),
        { archivo: archivo.value, elegidos: elegidos.value },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => (importando.value = true),
            onFinish: () => (importando.value = false),
            onSuccess: () => olvidar(),
            onError: (errores) =>
                (error.value =
                    errores.archivo ?? Object.values(errores)[0] ?? ''),
        },
    );
};

const fecha = (iso: string) =>
    new Date(iso).toLocaleDateString('es-AR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
</script>

<template>
    <Head title="Exportar e importar" />

    <div class="mx-auto w-full max-w-3xl space-y-8 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Exportar e importar</h1>
            <p class="text-sm text-muted-foreground">
                Guardá tus playlists, carpetas, grupos y scripts en un archivo,
                y cargalos de nuevo cuando quieras.
            </p>
        </div>

        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-medium">Exportar</h2>
            <p class="text-sm text-muted-foreground">
                Todo lo tuyo: {{ resumen }}. Para exportar una sola playlist,
                carpeta o script, usá el botón «Exportar» de su página.
            </p>
            <Button v-if="tieneAlgo" as-child>
                <a
                    :href="RespaldoController.exportar.url()"
                    data-test="exportar-todo"
                >
                    <FileJson class="size-4" />
                    Exportar todo lo mío
                </a>
            </Button>
            <Button v-else disabled>
                <FileJson class="size-4" />
                Exportar todo lo mío
            </Button>
        </section>

        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-medium">Importar</h2>
            <p class="text-sm text-muted-foreground">
                Elegí un archivo de Puya (.json). Lo que cargues entra como
                copias nuevas, tuyas y privadas: no cambia nada de lo que ya
                hay. Los temas que no tengas habilitados quedan afuera.
            </p>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    data-test="elegir-archivo"
                    @click="input?.click()"
                >
                    <Upload class="size-4" />
                    {{ archivo ? 'Elegir otro archivo' : 'Elegir archivo…' }}
                </Button>
                <span
                    v-if="archivo"
                    class="min-w-0 truncate text-sm text-muted-foreground"
                >
                    {{ archivo.name }}
                </span>
            </div>
            <input
                ref="input"
                type="file"
                accept=".json,application/json"
                class="hidden"
                data-test="archivo-importar"
                @change="alElegirArchivo"
            />
            <InputError :message="error" />

            <template v-if="contenido && filas">
                <p class="text-sm">
                    {{
                        contenido.tipo === 'backup'
                            ? 'Un backup de toda la app'
                            : 'Exportado'
                    }}
                    el {{ fecha(contenido.creado) }}.
                    <span
                        v-if="contenido.tipo === 'backup'"
                        class="text-muted-foreground"
                    >
                        Acá se cargan copias tuyas; para volver la app a como
                        estaba, el superadmin lo restaura desde Administración →
                        Backups.
                    </span>
                </p>

                <p
                    v-if="
                        !filas.carpetas.length &&
                        !filas.playlists.length &&
                        !filas.scripts.length
                    "
                    class="rounded-md border border-dashed p-4 text-center text-sm text-muted-foreground"
                >
                    El archivo está vacío.
                </p>
                <ElegirDelArchivo
                    v-else
                    v-model="elegidos"
                    :carpetas="filas.carpetas"
                    :playlists="filas.playlists"
                    :scripts="filas.scripts"
                />

                <div class="flex flex-wrap gap-2">
                    <Button
                        :disabled="!cuantosElegidos || importando"
                        data-test="importar"
                        @click="importar"
                    >
                        {{
                            importando
                                ? 'Importando…'
                                : `Importar ${cuantosElegidos}`
                        }}
                    </Button>
                    <Button variant="ghost" @click="olvidar">Cancelar</Button>
                </div>
            </template>
        </section>
    </div>
</template>
