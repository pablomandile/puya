<script setup lang="ts">
import { Boxes, Check, FileText, Folder, ListMusic, Minus } from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';

/**
 * Lo que trae un archivo (una exportación o un backup), con una casilla por
 * cosa: carpetas con sus playlists adentro, playlists sueltas, grupos y
 * scripts. Tildar una carpeta tilda también lo que tiene.
 */
export type FilaDelArchivo = {
    id: number;
    nombre: string;
    /** «4 temas y una pausa», «ahora se llama…». */
    detalle?: string | null;
    /** Una marca al costado: «Cambió», «Ya no está». */
    marca?: { texto: string; tono: 'neutro' | 'aviso' | 'peligro' } | null;
    grupo?: boolean;
    carpeta?: number | null;
};

export type Elegidos = {
    carpetas: number[];
    playlists: number[];
    scripts: number[];
};

const props = defineProps<{
    carpetas: FilaDelArchivo[];
    playlists: FilaDelArchivo[];
    scripts: FilaDelArchivo[];
}>();

const elegidos = defineModel<Elegidos>({ required: true });

const deCarpeta = (id: number) =>
    props.playlists.filter((p) => p.carpeta === id);

const sueltas = computed(() =>
    props.playlists.filter((p) => !p.carpeta && !p.grupo),
);
const grupos = computed(() =>
    props.playlists.filter((p) => !p.carpeta && p.grupo),
);

const total = computed(
    () => props.carpetas.length + props.playlists.length + props.scripts.length,
);
const cuantos = computed(
    () =>
        elegidos.value.carpetas.length +
        elegidos.value.playlists.length +
        elegidos.value.scripts.length,
);

const todo = computed(() =>
    cuantos.value === 0
        ? false
        : cuantos.value === total.value
          ? true
          : 'indeterminate',
);

const elegirTodo = (si: boolean | 'indeterminate') => {
    elegidos.value =
        si === true
            ? {
                  carpetas: props.carpetas.map((c) => c.id),
                  playlists: props.playlists.map((p) => p.id),
                  scripts: props.scripts.map((s) => s.id),
              }
            : { carpetas: [], playlists: [], scripts: [] };
};

const conOSin = (lista: number[], id: number, si: boolean) =>
    si ? [...new Set([...lista, id])] : lista.filter((x) => x !== id);

const alternar = (
    tipo: keyof Elegidos,
    id: number,
    si: boolean | 'indeterminate',
) => {
    const v = si === true;
    const nuevo = {
        ...elegidos.value,
        [tipo]: conOSin(elegidos.value[tipo], id, v),
    };

    if (tipo === 'carpetas') {
        for (const p of deCarpeta(id)) {
            nuevo.playlists = conOSin(nuevo.playlists, p.id, v);
        }
    }

    elegidos.value = nuevo;
};

const tonos = {
    neutro: 'bg-muted text-muted-foreground',
    aviso: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
    peligro: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-200',
};

type Seccion = {
    titulo: string;
    tipo: keyof Elegidos;
    icono: Component;
    filas: FilaDelArchivo[];
};

const secciones = computed<Seccion[]>(() =>
    [
        {
            titulo: 'Carpetas',
            tipo: 'carpetas' as const,
            icono: Folder,
            filas: props.carpetas,
        },
        {
            titulo: 'Playlists',
            tipo: 'playlists' as const,
            icono: ListMusic,
            filas: sueltas.value,
        },
        {
            titulo: 'Grupos',
            tipo: 'playlists' as const,
            icono: Boxes,
            filas: grupos.value,
        },
        {
            titulo: 'Scripts',
            tipo: 'scripts' as const,
            icono: FileText,
            filas: props.scripts,
        },
    ].filter((s) => s.filas.length),
);
</script>

<template>
    <div class="space-y-4" data-test="elegir-del-archivo">
        <label class="flex items-center gap-2 text-sm font-medium">
            <Checkbox
                :model-value="todo"
                data-test="elegir-todo"
                @update:model-value="elegirTodo"
            >
                <template #default="{ state }">
                    <Minus v-if="state === 'indeterminate'" class="size-3.5" />
                    <Check v-else class="size-3.5" />
                </template>
            </Checkbox>
            Elegir todo ({{ cuantos }} de {{ total }})
        </label>

        <section v-for="s in secciones" :key="s.titulo" class="space-y-1">
            <h3 class="text-sm font-medium text-muted-foreground">
                {{ s.titulo }}
            </h3>
            <ul class="divide-y rounded-md border">
                <li v-for="f in s.filas" :key="f.id">
                    <label
                        class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-muted/50"
                    >
                        <Checkbox
                            :model-value="elegidos[s.tipo].includes(f.id)"
                            :data-test="`elegir-${s.tipo}-${f.id}`"
                            @update:model-value="
                                (v) => alternar(s.tipo, f.id, v)
                            "
                        />
                        <component
                            :is="s.icono"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate">{{ f.nombre }}</span>
                            <span
                                v-if="f.detalle"
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ f.detalle }}
                            </span>
                        </span>
                        <span
                            v-if="f.marca"
                            class="shrink-0 rounded px-1.5 py-0.5 text-xs"
                            :class="tonos[f.marca.tono]"
                        >
                            {{ f.marca.texto }}
                        </span>
                    </label>

                    <!-- Lo que tiene adentro una carpeta, con sangría. -->
                    <ul
                        v-if="s.tipo === 'carpetas' && deCarpeta(f.id).length"
                        class="border-t"
                    >
                        <li v-for="p in deCarpeta(f.id)" :key="p.id">
                            <label
                                class="flex cursor-pointer items-center gap-3 py-2 pr-3 pl-9 text-sm hover:bg-muted/50"
                            >
                                <Checkbox
                                    :model-value="
                                        elegidos.playlists.includes(p.id)
                                    "
                                    :data-test="`elegir-playlists-${p.id}`"
                                    @update:model-value="
                                        (v) => alternar('playlists', p.id, v)
                                    "
                                />
                                <component
                                    :is="p.grupo ? Boxes : ListMusic"
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate">{{
                                        p.nombre
                                    }}</span>
                                    <span
                                        v-if="p.detalle"
                                        class="block truncate text-xs text-muted-foreground"
                                    >
                                        {{ p.detalle }}
                                    </span>
                                </span>
                                <span
                                    v-if="p.marca"
                                    class="shrink-0 rounded px-1.5 py-0.5 text-xs"
                                    :class="tonos[p.marca.tono]"
                                >
                                    {{ p.marca.texto }}
                                </span>
                            </label>
                        </li>
                    </ul>
                </li>
            </ul>
        </section>
    </div>
</template>
