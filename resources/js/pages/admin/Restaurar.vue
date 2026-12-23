<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, History } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackupsController from '@/actions/App/Http/Controllers/Admin/BackupsController';
import InputError from '@/components/InputError.vue';
import ElegirDelArchivo from '@/components/respaldo/ElegirDelArchivo.vue';
import type {
    Elegidos,
    FilaDelArchivo,
} from '@/components/respaldo/ElegirDelArchivo.vue';
import { Button } from '@/components/ui/button';
import { confirmar } from '@/composables/useConfirmar';
import { temasYPausas } from '@/lib/respaldo';

type Estado = 'igual' | 'cambio' | 'borrada';

type Cosa = {
    id: number;
    nombre: string;
    /** De quién es (si sigue estando). */
    de: string | null;
    ahora: string | null;
    estado: Estado;
};

const props = defineProps<{
    backup: {
        archivo: string;
        creado: string;
        original: string | null;
        motivo: string;
    };
    /** Agrupado: «playlists» o «carpetas» sueltas pisarían las de la barra lateral. */
    contenido: {
        carpetas: Cosa[];
        playlists: (Cosa & {
            grupo: boolean;
            carpeta: number | null;
            temas: number;
            pausas: number;
        })[];
        scripts: Cosa[];
    };
}>();

const cuando = (iso: string) =>
    new Date(iso).toLocaleString('es-AR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });

defineOptions({
    layout: (props: { backup: { archivo: string } }) => ({
        breadcrumbs: [
            { title: 'Backups', href: BackupsController.index() },
            {
                title: 'Restaurar',
                href: BackupsController.show(props.backup.archivo),
            },
        ],
    }),
});

const marcas: Record<Estado, FilaDelArchivo['marca']> = {
    igual: { texto: 'Igual', tono: 'neutro' },
    cambio: { texto: 'Cambió', tono: 'aviso' },
    borrada: { texto: 'Ya no está', tono: 'peligro' },
};

const renombrada = (c: Cosa) =>
    c.ahora !== null && c.ahora !== c.nombre
        ? `Ahora se llama «${c.ahora}»`
        : '';

const fila = (c: Cosa, detalle = ''): FilaDelArchivo => ({
    id: c.id,
    nombre: c.nombre,
    marca: marcas[c.estado],
    detalle:
        [c.de ? `de ${c.de}` : '', detalle, renombrada(c)]
            .filter(Boolean)
            .join(' · ') || null,
});

const filas = computed(() => ({
    carpetas: props.contenido.carpetas.map((c) => fila(c)),
    playlists: props.contenido.playlists.map((p) => ({
        ...fila(p, temasYPausas(p.temas, p.pausas) || 'Vacía'),
        grupo: p.grupo,
        carpeta: p.carpeta,
    })),
    scripts: props.contenido.scripts.map((s) => fila(s)),
}));

// De entrada, lo que cambió o ya no está: lo que está igual no hace falta restaurarlo.
const distinto = (lista: Cosa[]) =>
    lista.filter((c) => c.estado !== 'igual').map((c) => c.id);

const elegidos = ref<Elegidos>({
    carpetas: distinto(props.contenido.carpetas),
    playlists: distinto(props.contenido.playlists),
    scripts: distinto(props.contenido.scripts),
});

const cuantos = computed(
    () =>
        elegidos.value.carpetas.length +
        elegidos.value.playlists.length +
        elegidos.value.scripts.length,
);

const cuantosDistintos = computed(
    () =>
        distinto(props.contenido.carpetas).length +
        distinto(props.contenido.playlists).length +
        distinto(props.contenido.scripts).length,
);

const restaurando = ref(false);
const error = ref('');

const restaurar = async () => {
    if (
        !(await confirmar({
            titulo: `¿Restaurar ${cuantos.value === 1 ? 'una cosa' : `${cuantos.value} cosas`} del backup?`,
            mensaje:
                'Lo elegido vuelve a como estaba ese día; lo que se creó después no se toca. Antes se guarda un backup de cómo está todo ahora, y en cada playlist se puede deshacer.',
            accion: 'Restaurar',
        }))
    ) {
        return;
    }

    router.post(
        BackupsController.restaurar.url(props.backup.archivo),
        elegidos.value,
        {
            onStart: () => (restaurando.value = true),
            onFinish: () => (restaurando.value = false),
            onError: (e) => (error.value = Object.values(e)[0] ?? ''),
        },
    );
};
</script>

<template>
    <Head title="Restaurar un backup" />

    <div class="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
        <div class="space-y-1">
            <Button variant="ghost" size="sm" class="-ml-2" as-child>
                <Link :href="BackupsController.index()">
                    <ArrowLeft class="size-4" />
                    Backups
                </Link>
            </Button>
            <h1 class="text-xl font-semibold">
                Restaurar el backup del {{ cuando(backup.creado) }}
            </h1>
            <p class="text-sm text-muted-foreground">
                <template v-if="backup.original">
                    Subido; es del {{ cuando(backup.original) }}.
                </template>
                Elegí qué volver a como estaba. Lo que se creó después del
                backup no aparece acá y no se toca.
                <template v-if="cuantosDistintos === 0">
                    Todo está igual que en el backup.
                </template>
            </p>
        </div>

        <ElegirDelArchivo
            v-model="elegidos"
            :carpetas="filas.carpetas"
            :playlists="filas.playlists"
            :scripts="filas.scripts"
        />

        <InputError :message="error" />

        <div
            class="sticky bottom-0 flex flex-wrap gap-2 border-t bg-background py-3"
        >
            <Button
                :disabled="!cuantos || restaurando"
                data-test="restaurar"
                @click="restaurar"
            >
                <History class="size-4" />
                {{ restaurando ? 'Restaurando…' : `Restaurar ${cuantos}` }}
            </Button>
            <Button variant="ghost" as-child>
                <Link :href="BackupsController.index()">Cancelar</Link>
            </Button>
        </div>
    </div>
</template>
