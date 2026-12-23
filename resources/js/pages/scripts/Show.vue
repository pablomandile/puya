<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    AudioLines,
    Check,
    FileDown,
    FileJson,
    FileText,
    Hourglass,
    ListMusic,
    Loader2,
    Pencil,
    Plus,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import RespaldoController from '@/actions/App/Http/Controllers/RespaldoController';
import ScriptController from '@/actions/App/Http/Controllers/ScriptController';
import InputError from '@/components/InputError.vue';
import EtiquetaDeLugares from '@/components/lugares/EtiquetaDeLugares.vue';
import HabilitarEnLugares from '@/components/lugares/HabilitarEnLugares.vue';
import { Button } from '@/components/ui/button';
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
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useReproductor } from '@/composables/useReproductor';
import { useScripts } from '@/composables/useScripts';
import { duracion, duracionLarga } from '@/lib/formato';
import { pedirJson } from '@/lib/http';
import { textoDePausa } from '@/lib/pausa';
import type {
    BloqueDeScript,
    FilaCancion,
    LineaDeScript,
    ScriptDetalle,
} from '@/types/catalogo';

import type { LugaresDeItem } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

const props = defineProps<{
    lugares: LugaresDeItem;
    script: ScriptDetalle;
    bloques: BloqueDeScript[];
}>();

const page = usePage();
const editable = computed(() => props.script.editable);

/* ---------- Guardado automático (comentarios y notas) ---------- */

/** Lo que está en pantalla; el servidor se entera a los 800 ms de dejar de escribir. */
const comentarios = reactive<Record<number, string>>({});
const notas = reactive({ inicio: '', fin: '' });
const pendientes = new Map<string, ReturnType<typeof setTimeout>>();
const estado = ref<'guardando' | 'guardado' | 'error' | null>(null);
let enVuelo = 0;

const sincronizar = () => {
    for (const b of props.bloques) {
        for (const l of b.lineas) {
            // Lo que alguien está escribiendo no lo pisa una recarga.
            if (!pendientes.has(`linea-${l.id}`)) {
                comentarios[l.id] = l.comentario ?? '';
            }
        }
    }

    if (!pendientes.has('notas_inicio')) {
        notas.inicio = props.script.notasInicio ?? '';
    }

    if (!pendientes.has('notas_fin')) {
        notas.fin = props.script.notasFin ?? '';
    }
};

sincronizar();
watch(() => [props.bloques, props.script], sincronizar);

const guardarLuego = (clave: string, guardar: () => Promise<number>) => {
    clearTimeout(pendientes.get(clave));
    estado.value = 'guardando';

    pendientes.set(
        clave,
        setTimeout(async () => {
            pendientes.delete(clave);
            enVuelo++;

            try {
                const status = await guardar();
                estado.value = status === 200 ? 'guardado' : 'error';
            } catch {
                estado.value = 'error';
            } finally {
                enVuelo--;
            }
        }, 800),
    );
};

const comentar = (l: LineaDeScript) =>
    guardarLuego(
        `linea-${l.id}`,
        async () =>
            (
                await pedirJson(
                    ScriptController.comentar.url({
                        script: props.script.id,
                        linea: l.id,
                    }),
                    {
                        method: 'PATCH',
                        body: { comentario: comentarios[l.id] },
                    },
                )
            ).status,
    );

const guardarNotas = (cual: 'notas_inicio' | 'notas_fin') =>
    guardarLuego(
        cual,
        async () =>
            (
                await pedirJson(ScriptController.update.url(props.script.id), {
                    method: 'PATCH',
                    body: {
                        [cual]:
                            cual === 'notas_inicio' ? notas.inicio : notas.fin,
                    },
                })
            ).status,
    );

/** Que no se pierda lo último escrito al irse de la página. */
const avisarSiFalta = (e: BeforeUnloadEvent) => {
    if (pendientes.size || enVuelo) {
        e.preventDefault();
    }
};
window.addEventListener('beforeunload', avisarSiFalta);
onBeforeUnmount(() =>
    window.removeEventListener('beforeunload', avisarSiFalta),
);

/** Los campos crecen con el texto (field-sizing todavía no está en todos lados). */
const ajustar = (el: HTMLTextAreaElement | null) => {
    if (el) {
        el.style.height = 'auto';
        el.style.height = `${el.scrollHeight}px`;
    }
};
const ajustarTodos = () =>
    nextTick(() =>
        document
            .querySelectorAll<HTMLTextAreaElement>('textarea[data-crece]')
            .forEach(ajustar),
    );
watch(() => props.bloques, ajustarTodos, { immediate: true });

/* ---------- Playlists: soltar o elegir ---------- */

const { traePlaylist, soltar, agregarPlaylist } = useScripts();
const sobre = ref(false);

const alPasar = (e: DragEvent) => {
    if (editable.value && traePlaylist(e)) {
        e.preventDefault();
        e.dataTransfer!.dropEffect = 'copy';
        sobre.value = true;
    }
};

const alSoltar = (e: DragEvent) => {
    if (editable.value && traePlaylist(e)) {
        e.preventDefault();
        sobre.value = false;
        soltar(e, props.script.id);
    }
};

const quitarBloque = async (b: BloqueDeScript) => {
    if (
        await confirmar({
            titulo: `¿Quitar «${b.titulo}» del script?`,
            mensaje: 'Se pierden sus comentarios. La playlist no se toca.',
            accion: 'Quitar',
            peligro: true,
        })
    ) {
        router.delete(
            ScriptController.quitarBloque.url({
                script: props.script.id,
                bloque: b.id,
            }),
            {
                preserveScroll: true,
                preserveState: true,
                only: ['script', 'bloques'],
            },
        );
    }
};

/* ---------- Escuchar ---------- */

const {
    cancion: actual,
    sonando,
    reproducir,
    alternar,
    tocarFila,
} = useReproductor();

/** Lo que se puede escuchar: las líneas cuyo tema sigue en el catálogo. */
const cola = computed<{ linea: number; fila: FilaCancion }[]>(() =>
    props.bloques.flatMap((b) =>
        b.lineas
            .filter((l) => l.fila !== null)
            .map((l) => ({ linea: l.id, fila: l.fila! })),
    ),
);

const esLaActual = (l: LineaDeScript) =>
    l.fila !== null && actual.value?.id === l.fila.id;

const escuchar = (l: LineaDeScript) => {
    if (esLaActual(l)) {
        alternar();

        return;
    }

    const i = cola.value.findIndex((c) => c.linea === l.id);

    if (i >= 0) {
        reproducir(
            cola.value.map((c) => c.fila),
            i,
        );
    }
};

/* ---------- Renombrar y borrar ---------- */

const renombrarAbierto = ref(false);
const nombre = ref('');
const errorNombre = ref('');

const abrirRenombrar = () => {
    nombre.value = props.script.nombre;
    errorNombre.value = '';
    renombrarAbierto.value = true;
};

const renombrar = () => {
    router.patch(
        ScriptController.update.url(props.script.id),
        { nombre: nombre.value },
        {
            preserveScroll: true,
            onSuccess: () => (renombrarAbierto.value = false),
            onError: (e) => (errorNombre.value = e.nombre ?? ''),
        },
    );
};

const borrar = async () => {
    if (
        await confirmar({
            titulo: `¿Borrar el script «${props.script.nombre}»?`,
            mensaje: 'Las playlists no se tocan.',
            accion: 'Borrar',
            peligro: true,
        })
    ) {
        router.delete(ScriptController.destroy.url(props.script.id));
    }
};

const actualizado = computed(() =>
    props.script.actualizado
        ? new Date(props.script.actualizado).toLocaleDateString('es-AR', {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          })
        : '',
);
</script>

<template>
    <Head :title="script.nombre" />

    <div
        class="relative min-h-full space-y-6 py-4 md:py-6"
        data-test="script"
        @dragover="alPasar"
        @dragleave.self="sobre = false"
        @drop="alSoltar"
    >
        <!-- Al arrastrar una playlist por encima: dónde va a caer. -->
        <div
            v-if="sobre"
            class="pointer-events-none absolute inset-2 z-10 flex items-center justify-center rounded-xl border-2 border-dashed border-primary bg-background/80 text-sm font-medium"
        >
            Soltala para agregarla al final del script
        </div>

        <header class="space-y-2 px-4 md:px-6">
            <p
                class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                <FileText class="size-3.5" />
                Script
            </p>
            <h1 class="text-2xl font-bold wrap-break-word md:text-3xl">
                {{ script.nombre }}
            </h1>
            <p class="text-sm text-muted-foreground">
                De {{ script.autor }} · actualizado {{ actualizado }} ·
                {{ script.temas }} {{ script.temas === 1 ? 'tema' : 'temas' }}
                <template v-if="script.temas">
                    · {{ duracionLarga(script.duracionTotal) }}
                </template>
                <span
                    v-if="estado"
                    class="ml-1 inline-flex items-center gap-1"
                    :class="{ 'text-destructive': estado === 'error' }"
                    aria-live="polite"
                    data-test="estado-guardado"
                >
                    ·
                    <Loader2
                        v-if="estado === 'guardando'"
                        class="size-3 animate-spin"
                    />
                    <Check v-else-if="estado === 'guardado'" class="size-3" />
                    {{
                        {
                            guardando: 'Guardando…',
                            guardado: 'Guardado',
                            error: 'No se pudo guardar',
                        }[estado]
                    }}
                </span>
            </p>
            <EtiquetaDeLugares
                v-if="script.mio || lugares.puedeHabilitar"
                :se-ve-en="lugares.seVeEn"
                que="script"
            />

            <div class="flex flex-wrap items-center gap-2 pt-2">
                <HabilitarEnLugares
                    v-if="lugares.puedeHabilitar"
                    tipo="script"
                    :id="script.id"
                    :lugares="lugares"
                />
                <Button size="sm" as-child>
                    <a
                        :href="ScriptController.pdf.url(script.id)"
                        data-test="exportar-pdf"
                    >
                        <FileDown class="size-4" />
                        Exportar PDF
                    </a>
                </Button>
                <Button size="sm" variant="outline" as-child>
                    <a :href="ScriptController.texto.url(script.id)">
                        <FileText class="size-4" />
                        Descargar .txt
                    </a>
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    title="Un archivo de Puya con este script, para cargarlo después desde «Exportar e importar»"
                    as-child
                >
                    <a
                        :href="RespaldoController.script.url(script.id)"
                        data-test="exportar-script"
                    >
                        <FileJson class="size-4" />
                        Exportar
                    </a>
                </Button>

                <template v-if="editable">
                    <DropdownMenu :modal="false">
                        <DropdownMenuTrigger as-child>
                            <Button
                                size="sm"
                                variant="outline"
                                data-test="agregar-playlist"
                            >
                                <Plus class="size-4" />
                                Agregar playlist…
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="start"
                            class="max-h-80 w-64 overflow-y-auto"
                        >
                            <DropdownMenuLabel
                                class="text-xs text-muted-foreground"
                            >
                                Se copia al final del script
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="p in page.props.playlists"
                                :key="p.id"
                                @select="agregarPlaylist(script.id, p.id)"
                            >
                                <ListMusic class="size-4" />
                                <span class="truncate">{{ p.nombre }}</span>
                                <span
                                    v-if="!p.mia"
                                    class="ml-auto truncate text-xs text-muted-foreground"
                                    >{{ p.autor }}</span
                                >
                            </DropdownMenuItem>
                            <p
                                v-if="!page.props.playlists.length"
                                class="px-2 py-1.5 text-sm text-muted-foreground"
                            >
                                Todavía no hay playlists.
                            </p>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Button size="sm" variant="outline" @click="abrirRenombrar">
                        <Pencil class="size-4" />
                        Renombrar
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        @click="borrar"
                    >
                        <Trash2 class="size-4" />
                        Borrar script
                    </Button>
                </template>
            </div>
        </header>

        <!-- Notas de inicio. -->
        <section
            v-if="editable || notas.inicio"
            class="px-4 md:px-6"
            aria-label="Notas"
        >
            <h2
                class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Notas
            </h2>
            <textarea
                v-if="editable"
                v-model="notas.inicio"
                data-crece
                rows="2"
                maxlength="20000"
                placeholder="Indicaciones generales: el orden, las luces, quién presenta…"
                class="w-full resize-none overflow-hidden rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                data-test="notas-inicio"
                @input="
                    ajustar($event.target as HTMLTextAreaElement);
                    guardarNotas('notas_inicio');
                "
            />
            <p v-else class="text-sm whitespace-pre-line">
                {{ notas.inicio }}
            </p>
        </section>

        <div
            v-if="!bloques.length"
            class="mx-4 rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground md:mx-6"
        >
            <template v-if="editable">
                Arrastrá una playlist desde el menú y soltala acá, o usá
                «Agregar playlist…».
            </template>
            <template v-else>Este script todavía no tiene playlists.</template>
        </div>

        <!-- Un bloque por playlist copiada. -->
        <section
            v-for="b in bloques"
            :key="b.id"
            class="space-y-2 px-4 md:px-6"
            :data-test="`bloque-${b.id}`"
        >
            <div class="flex items-center gap-2 border-b pb-1.5">
                <h2 class="min-w-0 flex-1 truncate text-lg font-semibold">
                    {{ b.titulo }}
                </h2>
                <span class="shrink-0 text-sm text-muted-foreground"
                    >{{ b.temas }} {{ b.temas === 1 ? 'tema' : 'temas' }} ·
                    {{ duracion(b.duracion) }}</span
                >
                <Button
                    v-if="editable"
                    size="icon"
                    variant="ghost"
                    class="size-8 shrink-0 text-muted-foreground hover:text-destructive"
                    :aria-label="`Quitar ${b.titulo} del script`"
                    title="Quitar del script"
                    @click="quitarBloque(b)"
                >
                    <X class="size-4" />
                </Button>
            </div>

            <ol class="divide-y divide-border/60">
                <li
                    v-for="l in b.lineas"
                    :key="l.id"
                    class="group py-2"
                    :data-test="`linea-${l.id}`"
                >
                    <!-- Una pausa: el mismo separador que en la playlist. -->
                    <div
                        v-if="l.esPausa"
                        class="flex items-center gap-3 text-sm select-none"
                    >
                        <span class="w-6 shrink-0" />
                        <span
                            class="flex-1 border-t border-dashed border-muted-foreground/30"
                        />
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border bg-background px-2.5 py-0.5 text-xs text-muted-foreground tabular-nums"
                            data-test="pildora"
                        >
                            <Hourglass class="size-3" />
                            Pausa · {{ textoDePausa(l.duracion ?? 0) }}
                        </span>
                        <span
                            class="flex-1 border-t border-dashed border-muted-foreground/30"
                        />
                    </div>
                    <div
                        v-else
                        class="flex items-baseline gap-3 rounded text-sm select-none"
                        :class="{
                            'cursor-default': l.fila,
                            'font-medium': esLaActual(l),
                        }"
                        :title="
                            l.fila
                                ? 'Doble clic para escucharla'
                                : 'Este tema ya no está en la biblioteca'
                        "
                        @click="l.fila && tocarFila($event, () => escuchar(l))"
                        @dblclick="
                            l.fila && tocarFila($event, () => escuchar(l))
                        "
                    >
                        <span
                            class="w-6 shrink-0 text-right text-muted-foreground tabular-nums"
                        >
                            <AudioLines
                                v-if="esLaActual(l) && sonando"
                                class="inline size-4 text-foreground"
                            />
                            <template v-else>{{ l.numero }}.</template>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="wrap-anywhere">{{ l.titulo }}</span>
                            <span
                                v-if="l.tramo"
                                class="text-muted-foreground tabular-nums"
                                :data-test="`tramo-${l.id}`"
                            >
                                ({{ l.tramo }})</span
                            >
                            <span
                                v-if="l.interprete || l.album"
                                class="wrap-anywhere text-muted-foreground"
                            >
                                —
                                {{
                                    [l.interprete, l.album]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </span>
                        <span
                            class="shrink-0 text-muted-foreground tabular-nums"
                            >{{ duracion(l.duracion) }}</span
                        >
                    </div>

                    <div class="mt-1 pl-9">
                        <textarea
                            v-if="editable"
                            v-model="comentarios[l.id]"
                            data-crece
                            rows="1"
                            maxlength="5000"
                            :aria-label="
                                l.esPausa
                                    ? 'Comentario de la pausa'
                                    : `Comentario de ${l.titulo}`
                            "
                            placeholder="Comentario…"
                            class="w-full resize-none overflow-hidden rounded-md border border-transparent bg-transparent px-2 py-1 text-sm text-[#a0457a] italic outline-none placeholder:text-muted-foreground/50 placeholder:not-italic hover:border-input focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:text-[#f49ac1]"
                            :data-test="`comentario-${l.id}`"
                            @input="
                                ajustar($event.target as HTMLTextAreaElement);
                                comentar(l);
                            "
                        />
                        <p
                            v-else-if="comentarios[l.id]"
                            class="px-2 text-sm whitespace-pre-line text-[#a0457a] italic dark:text-[#f49ac1]"
                        >
                            {{ comentarios[l.id] }}
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <p
            v-if="bloques.length > 1"
            class="px-4 text-right text-sm font-semibold md:px-6"
        >
            Total: {{ duracion(script.duracionTotal) }}
        </p>

        <!-- Notas finales. -->
        <section
            v-if="editable || notas.fin"
            class="px-4 md:px-6"
            aria-label="Notas finales"
        >
            <h2
                class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Notas finales
            </h2>
            <textarea
                v-if="editable"
                v-model="notas.fin"
                data-crece
                rows="2"
                maxlength="20000"
                placeholder="Cierre, agradecimientos…"
                class="w-full resize-none overflow-hidden rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                data-test="notas-fin"
                @input="
                    ajustar($event.target as HTMLTextAreaElement);
                    guardarNotas('notas_fin');
                "
            />
            <p v-else class="text-sm whitespace-pre-line">{{ notas.fin }}</p>
        </section>
    </div>

    <Dialog v-model:open="renombrarAbierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="renombrar">
                <DialogHeader>
                    <DialogTitle>Renombrar script</DialogTitle>
                </DialogHeader>
                <div class="space-y-2">
                    <Label for="script-nombre">Nombre</Label>
                    <Input
                        id="script-nombre"
                        v-model="nombre"
                        maxlength="150"
                        required
                    />
                    <InputError :message="errorNombre" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="renombrarAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="!nombre.trim()">
                        Guardar
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
