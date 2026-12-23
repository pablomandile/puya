<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import ActividadController from '@/actions/App/Http/Controllers/Admin/ActividadController';
import EstadisticasController from '@/actions/App/Http/Controllers/Admin/EstadisticasController';
import { Button } from '@/components/ui/button';

type FiltroLugar = number | 'ninguno' | null;

type FilaLugar = {
    id: number | 'ninguno';
    nombre: string;
    /** Cuántas personas tiene el lugar (null: «Sin lugar»). */
    miembros: number | null;
    activas: number;
    segundos: number;
    reproducciones: number;
    cambios: number;
};

type FilaPersona = {
    id: number;
    name: string;
    lugares: string;
    ultimo: string | null;
    dias: number;
    segundos: number;
    reproducciones: number;
    cambios: number;
};

type FilaTop = {
    id: number;
    nombre: string;
    detalle: string | null;
    url: string;
    segundos: number;
    reproducciones: number;
    personas: number;
};

const props = defineProps<{
    filtro: { dias: number; lugar: FiltroLugar; usuario: number | null };
    periodos: number[];
    desde: string | null;
    totales: {
        personas: number;
        segundos: number;
        reproducciones: number;
        cambios: number;
    };
    porLugar: FilaLugar[];
    porPersona: FilaPersona[];
    temas: FilaTop[];
    albums: FilaTop[];
    playlists: FilaTop[];
    lugares: { id: number; nombre: string }[];
    usuarios: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Estadísticas', href: EstadisticasController.index() },
        ],
    },
});

const nombreDelPeriodo = (dias: number) =>
    ({ 7: '7 días', 30: '30 días', 90: '90 días', 365: 'Un año', 0: 'Todo' })[
        dias
    ] ?? `${dias} días`;

const filtrar = (cambio: Partial<typeof props.filtro>) => {
    const query = { ...props.filtro, ...cambio };

    router.get(
        EstadisticasController.index.url({
            query: Object.fromEntries(
                Object.entries(query).filter(([, v]) => v !== null),
            ),
        }),
        {},
        { preserveScroll: true },
    );
};

const alElegirLugar = (e: Event) => {
    const v = (e.target as HTMLSelectElement).value;
    filtrar({
        lugar: v === '' ? null : v === 'ninguno' ? 'ninguno' : Number(v),
    });
};

const alElegirPersona = (e: Event) => {
    const v = (e.target as HTMLSelectElement).value;
    filtrar({ usuario: v ? Number(v) : null });
};

/** «12 h 05 min», «35 min», «menos de 1 min», «—». */
const tiempo = (segundos: number) => {
    if (segundos <= 0) {
        return '—';
    }

    const minutos = Math.round(segundos / 60);

    if (minutos < 1) {
        return 'menos de 1 min';
    }

    const h = Math.floor(minutos / 60);
    const m = minutos % 60;

    return h > 0 ? `${h} h ${String(m).padStart(2, '0')} min` : `${m} min`;
};

/** Horas, para los recuadros: «12,5 h», o minutos si es menos de una. */
const horas = (segundos: number) =>
    segundos < 3600
        ? segundos > 0
            ? tiempo(segundos)
            : '0 min'
        : `${(segundos / 3600).toLocaleString('es-AR', { maximumFractionDigits: 1 })} h`;

const numero = (n: number) => (n ? n.toLocaleString('es-AR') : '—');

/** «hoy 15:40», «ayer 09:12», «12 dic». */
const cuando = (iso: string | null) => {
    if (!iso) {
        return 'Nunca';
    }

    const f = new Date(iso);
    const hoy = new Date();
    const ayer = new Date();
    ayer.setDate(hoy.getDate() - 1);
    const hora = f.toLocaleTimeString('es-AR', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });

    if (f.toDateString() === hoy.toDateString()) {
        return `hoy ${hora}`;
    }

    if (f.toDateString() === ayer.toDateString()) {
        return `ayer ${hora}`;
    }

    return f.toLocaleDateString('es-AR', {
        day: 'numeric',
        month: 'short',
        year: f.getFullYear() === hoy.getFullYear() ? undefined : 'numeric',
    });
};

const fechaLarga = (iso: string) =>
    new Date(iso).toLocaleDateString('es-AR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

const tops = [
    { clave: 'temas', titulo: 'Temas más escuchados' },
    { clave: 'albums', titulo: 'Álbumes más escuchados' },
    { clave: 'playlists', titulo: 'Playlists más escuchadas' },
] as const;
</script>

<template>
    <Head title="Estadísticas" />

    <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Estadísticas</h1>
            <p class="text-sm text-muted-foreground">
                Quién entra, cuánto escucha y qué, por persona y por lugar. El
                lugar es desde donde estaba la persona en ese momento.
                <template v-if="desde">
                    Se registra desde el {{ fechaLarga(desde) }}.
                </template>
                <template v-else> Todavía no hay datos registrados. </template>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <nav class="flex flex-wrap gap-1" aria-label="Período">
                <Button
                    v-for="d in periodos"
                    :key="d"
                    size="sm"
                    :variant="filtro.dias === d ? 'secondary' : 'ghost'"
                    :data-test="`periodo-${d}`"
                    @click="filtrar({ dias: d })"
                >
                    {{ nombreDelPeriodo(d) }}
                </Button>
            </nav>

            <label class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground">Lugar</span>
                <select
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                    :value="filtro.lugar ?? ''"
                    data-test="estadisticas-lugar"
                    @change="alElegirLugar"
                >
                    <option value="">Todos</option>
                    <option v-for="l in lugares" :key="l.id" :value="l.id">
                        {{ l.nombre }}
                    </option>
                    <option value="ninguno">Sin lugar (superadmin)</option>
                </select>
            </label>

            <label class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground">Persona</span>
                <select
                    class="h-9 max-w-48 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                    :value="filtro.usuario ?? ''"
                    data-test="estadisticas-persona"
                    @change="alElegirPersona"
                >
                    <option value="">Todas</option>
                    <option v-for="u in usuarios" :key="u.id" :value="u.id">
                        {{ u.name }}
                    </option>
                </select>
            </label>
        </div>

        <!-- Los totales del período, con los filtros. -->
        <dl
            class="grid grid-cols-2 gap-3 md:grid-cols-4"
            data-test="estadisticas-totales"
        >
            <div class="rounded-lg border p-4">
                <dt class="text-sm text-muted-foreground">
                    Personas que entraron
                </dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ totales.personas.toLocaleString('es-AR') }}
                </dd>
            </div>
            <div class="rounded-lg border p-4">
                <dt class="text-sm text-muted-foreground">Tiempo escuchado</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ horas(totales.segundos) }}
                </dd>
            </div>
            <div class="rounded-lg border p-4">
                <dt class="text-sm text-muted-foreground">Reproducciones</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ totales.reproducciones.toLocaleString('es-AR') }}
                </dd>
            </div>
            <div class="rounded-lg border p-4">
                <dt class="text-sm text-muted-foreground">Cambios</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ totales.cambios.toLocaleString('es-AR') }}
                </dd>
            </div>
        </dl>
        <p class="-mt-5 text-xs text-muted-foreground">
            Una reproducción es un tema escuchado por lo menos 30 segundos. El
            tiempo cuenta lo que sonó de verdad: adelantar no suma. Lo que se
            escucha sin conexión no se registra.
        </p>

        <!-- Por lugar: siempre todos, con el período y la persona elegidos. -->
        <section class="space-y-2">
            <h2 class="font-medium">Por lugar</h2>
            <div class="overflow-x-auto rounded-md border">
                <table class="w-full text-sm" data-test="estadisticas-lugares">
                    <thead class="text-left text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-3 py-2 font-medium">Lugar</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Entraron
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Tiempo
                            </th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Reproducciones
                            </th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Cambios
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="l in porLugar"
                            :key="l.id"
                            class="border-b last:border-0"
                            :class="filtro.lugar === l.id ? 'bg-muted/60' : ''"
                        >
                            <td class="px-3 py-2">
                                <button
                                    type="button"
                                    class="text-left hover:underline"
                                    :title="`Ver solo ${l.nombre}`"
                                    @click="
                                        filtrar({
                                            lugar:
                                                filtro.lugar === l.id
                                                    ? null
                                                    : l.id,
                                        })
                                    "
                                >
                                    {{ l.nombre }}
                                </button>
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ l.activas }}
                                <span
                                    v-if="l.miembros !== null"
                                    class="text-muted-foreground"
                                    >de {{ l.miembros }}</span
                                >
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ tiempo(l.segundos) }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                {{ numero(l.reproducciones) }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                {{ numero(l.cambios) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Por persona: las del lugar elegido, más quien haya hecho algo. -->
        <section class="space-y-2">
            <h2 class="font-medium">Por persona</h2>
            <div class="overflow-x-auto rounded-md border">
                <table class="w-full text-sm" data-test="estadisticas-personas">
                    <thead class="text-left text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-3 py-2 font-medium">Persona</th>
                            <th class="px-3 py-2 font-medium">Último acceso</th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Días
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Tiempo
                            </th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Reprod.
                            </th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Cambios
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in porPersona"
                            :key="p.id"
                            class="border-b last:border-0"
                            :class="
                                filtro.usuario === p.id ? 'bg-muted/60' : ''
                            "
                        >
                            <td class="px-3 py-2">
                                <button
                                    type="button"
                                    class="text-left font-medium hover:underline"
                                    :title="`Ver solo lo de ${p.name}`"
                                    @click="
                                        filtrar({
                                            usuario:
                                                filtro.usuario === p.id
                                                    ? null
                                                    : p.id,
                                        })
                                    "
                                >
                                    {{ p.name }}
                                </button>
                                <p
                                    v-if="p.lugares"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ p.lugares }}
                                </p>
                            </td>
                            <td
                                class="px-3 py-2 whitespace-nowrap"
                                :class="p.ultimo ? '' : 'text-muted-foreground'"
                            >
                                {{ cuando(p.ultimo) }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                {{ numero(p.dias) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ tiempo(p.segundos) }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                {{ numero(p.reproducciones) }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                <Link
                                    v-if="p.cambios"
                                    :href="
                                        ActividadController.index({
                                            query: { usuario: p.id },
                                        })
                                    "
                                    class="hover:underline"
                                    title="Ver sus cambios en Actividad"
                                >
                                    {{ numero(p.cambios) }}
                                </Link>
                                <template v-else>—</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted-foreground">
                Días: cuántos días distintos entró en el período. El último
                acceso es el de siempre, no solo del período.
            </p>
        </section>

        <!-- Lo más escuchado, con todos los filtros. -->
        <div class="space-y-6">
            <section v-for="t in tops" :key="t.clave" class="space-y-2">
                <h2 class="font-medium">{{ t.titulo }}</h2>
                <p
                    v-if="!props[t.clave].length"
                    class="rounded-md border border-dashed p-4 text-center text-sm text-muted-foreground"
                >
                    Nada en este período.
                </p>
                <ol
                    v-else
                    class="divide-y rounded-md border text-sm"
                    :data-test="`top-${t.clave}`"
                >
                    <li
                        v-for="(f, i) in props[t.clave]"
                        :key="f.id"
                        class="flex items-baseline gap-3 px-3 py-2"
                    >
                        <span
                            class="w-4 shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                            >{{ i + 1 }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <Link
                                :href="f.url"
                                class="block truncate hover:underline"
                                >{{ f.nombre }}</Link
                            >
                            <p
                                v-if="f.detalle"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ f.detalle }}
                            </p>
                        </div>
                        <div
                            class="shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                        >
                            <p class="text-sm text-foreground">
                                {{ f.reproducciones }}
                                {{ f.reproducciones === 1 ? 'vez' : 'veces' }}
                            </p>
                            <p>
                                {{ tiempo(f.segundos) }} ·
                                {{ f.personas }}
                                {{ f.personas === 1 ? 'persona' : 'personas' }}
                            </p>
                        </div>
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
