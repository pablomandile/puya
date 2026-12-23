<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import ActividadController from '@/actions/App/Http/Controllers/Admin/ActividadController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Linea = {
    id: number;
    cuando: string | null;
    usuario: { id: number; name: string } | null;
    tipo: string;
    nombre: string;
    /** Si todavía existe: el enlace para ir a verlo. */
    url: string | null;
    descripcion: string;
};

const props = defineProps<{
    lineas: Linea[];
    pagina: {
        actual: number;
        ultima: number;
        total: number;
        anterior: string | null;
        siguiente: string | null;
    };
    filtro: { usuario: number | null; tipo: string | null };
    tipos: { valor: string; nombre: string }[];
    usuarios: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Actividad', href: ActividadController.index() },
        ],
    },
});

/** Un tipo en singular, para la etiqueta de cada línea. */
const singular: Record<string, string> = {
    playlist: 'Playlist',
    carpeta: 'Carpeta',
    script: 'Script',
    album: 'Álbum',
    lugar: 'Lugar',
    usuario: 'Usuario',
    nube: 'Nube',
    backup: 'Backup',
};

const filtrar = (cambio: { usuario?: number | null; tipo?: string | null }) => {
    const query = { ...props.filtro, ...cambio };

    router.get(
        ActividadController.index.url({
            query: Object.fromEntries(
                Object.entries(query).filter(([, v]) => v !== null && v !== ''),
            ),
        }),
        {},
        { preserveScroll: false },
    );
};

const alElegirUsuario = (e: Event) => {
    const valor = (e.target as HTMLSelectElement).value;
    filtrar({ usuario: valor ? Number(valor) : null });
};

/** «Hoy», «Ayer» o «lunes 21 de diciembre». */
const dia = (iso: string | null) => {
    if (!iso) {
        return 'Sin fecha';
    }

    const fecha = new Date(iso);
    const hoy = new Date();
    const ayer = new Date();
    ayer.setDate(hoy.getDate() - 1);

    if (fecha.toDateString() === hoy.toDateString()) {
        return 'Hoy';
    }

    if (fecha.toDateString() === ayer.toDateString()) {
        return 'Ayer';
    }

    return fecha.toLocaleDateString('es-AR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: fecha.getFullYear() === hoy.getFullYear() ? undefined : 'numeric',
    });
};

const hora = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleTimeString('es-AR', {
              hour: '2-digit',
              minute: '2-digit',
              hour12: false,
          })
        : '';

/** Las líneas agrupadas por día, en orden (lo más nuevo arriba). */
const porDia = computed(() => {
    const grupos: { dia: string; lineas: Linea[] }[] = [];

    for (const linea of props.lineas) {
        const d = dia(linea.cuando);
        const ultimo = grupos[grupos.length - 1];

        if (ultimo && ultimo.dia === d) {
            ultimo.lineas.push(linea);
        } else {
            grupos.push({ dia: d, lineas: [linea] });
        }
    }

    return grupos;
});
</script>

<template>
    <Head title="Actividad" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Actividad</h1>
            <p class="text-sm text-muted-foreground">
                Quién cambió qué y cuándo: playlists, carpetas, scripts,
                álbumes, lugares, usuarios, la nube y los backups. Lo más nuevo,
                arriba.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground">Persona</span>
                <select
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                    :value="filtro.usuario ?? ''"
                    data-test="actividad-usuario"
                    @change="alElegirUsuario"
                >
                    <option value="">Todas</option>
                    <option v-for="u in usuarios" :key="u.id" :value="u.id">
                        {{ u.name }}
                    </option>
                </select>
            </label>

            <nav class="flex flex-wrap gap-1" aria-label="Filtrar por tipo">
                <Button
                    size="sm"
                    :variant="filtro.tipo === null ? 'secondary' : 'ghost'"
                    @click="filtrar({ tipo: null })"
                >
                    Todo
                </Button>
                <Button
                    v-for="t in tipos"
                    :key="t.valor"
                    size="sm"
                    :variant="filtro.tipo === t.valor ? 'secondary' : 'ghost'"
                    :data-test="`actividad-tipo-${t.valor}`"
                    @click="filtrar({ tipo: t.valor })"
                >
                    {{ t.nombre }}
                </Button>
            </nav>
        </div>

        <p
            v-if="!lineas.length"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            No hay nada registrado con esos filtros.
        </p>

        <section v-for="g in porDia" :key="g.dia" class="space-y-2">
            <h2
                class="text-sm font-medium text-muted-foreground first-letter:uppercase"
            >
                {{ g.dia }}
            </h2>
            <ul class="divide-y rounded-md border" data-test="actividad">
                <li
                    v-for="l in g.lineas"
                    :key="l.id"
                    class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-2.5 text-sm"
                >
                    <span
                        class="w-11 shrink-0 text-xs text-muted-foreground tabular-nums"
                    >
                        {{ hora(l.cuando) }}
                    </span>
                    <button
                        v-if="l.usuario"
                        type="button"
                        class="shrink-0 font-medium hover:underline"
                        :title="`Ver solo lo de ${l.usuario.name}`"
                        @click="filtrar({ usuario: l.usuario.id })"
                    >
                        {{ l.usuario.name }}
                    </button>
                    <span v-else class="shrink-0 text-muted-foreground italic">
                        Cuenta borrada
                    </span>
                    <span class="min-w-0 flex-1 basis-60">
                        {{ l.descripcion }}
                        <span class="text-muted-foreground">—</span>
                        <Badge
                            variant="outline"
                            class="mx-1 align-middle font-normal"
                        >
                            {{ singular[l.tipo] ?? l.tipo }}
                        </Badge>
                        <Link
                            v-if="l.url"
                            :href="l.url"
                            class="underline-offset-2 hover:underline"
                        >
                            {{ l.nombre }}
                        </Link>
                        <span
                            v-else
                            :title="
                                ['usuario', 'nube', 'backup'].includes(l.tipo)
                                    ? undefined
                                    : 'Ya no existe'
                            "
                            >{{ l.nombre }}</span
                        >
                    </span>
                </li>
            </ul>
        </section>

        <nav
            v-if="pagina.ultima > 1"
            class="flex items-center justify-between gap-2 text-sm"
            aria-label="Páginas"
        >
            <Button
                size="sm"
                variant="outline"
                :disabled="!pagina.anterior"
                as-child
            >
                <Link v-if="pagina.anterior" :href="pagina.anterior"
                    >Más nuevo</Link
                >
                <span v-else>Más nuevo</span>
            </Button>
            <span class="text-muted-foreground">
                Página {{ pagina.actual }} de {{ pagina.ultima }} ·
                {{ pagina.total }} cambios
            </span>
            <Button
                size="sm"
                variant="outline"
                :disabled="!pagina.siguiente"
                as-child
            >
                <Link v-if="pagina.siguiente" :href="pagina.siguiente"
                    >Más viejo</Link
                >
                <span v-else>Más viejo</span>
            </Button>
        </nav>
    </div>
</template>
