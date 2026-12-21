<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Search, Trash2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import LugaresController from '@/actions/App/Http/Controllers/Admin/LugaresController';
import InputError from '@/components/InputError.vue';
import LogoDeLugar from '@/components/lugares/LogoDeLugar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { TipoDeLugar } from '@/types/lugares';
import { NOMBRE_DEL_TIPO } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

type Opcion = { id: number; nombre: string; detalle: string | null };
type Pestania = 'albums' | 'carpetas' | 'playlists' | 'scripts' | 'personas';

const props = defineProps<{
    lugar: {
        id: number;
        nombre: string;
        tipo: TipoDeLugar;
        logo: string | null;
    };
    /** No van sueltos: «playlists» y «scripts» pisarían los de la barra lateral. */
    opciones: Record<Pestania, Opcion[]>;
    elegidos: Record<Pestania, number[]>;
    /** Nombre, tipo, logo y borrarlo: sólo el superadmin. */
    puedeEditarlo: boolean;
}>();

defineOptions({
    layout: (props: { lugar: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Lugares', href: LugaresController.index() },
            {
                title: props.lugar.nombre,
                href: LugaresController.show(props.lugar.id),
            },
        ],
    }),
});

const pestanias: { valor: Pestania; nombre: string; ayuda: string }[] = [
    {
        valor: 'albums',
        nombre: 'Álbumes',
        ayuda: 'Los álbumes que se escuchan en este lugar.',
    },
    {
        valor: 'carpetas',
        nombre: 'Carpetas',
        ayuda: 'Con la carpeta se ven todas sus playlists. Al sumar una, también se habilitan acá los álbumes de sus temas.',
    },
    {
        valor: 'playlists',
        nombre: 'Playlists',
        ayuda: 'Las que no están en una carpeta. Al sumar una, también se habilitan acá los álbumes de sus temas.',
    },
    {
        valor: 'scripts',
        nombre: 'Scripts',
        ayuda: 'Al sumar un script, también se habilitan acá los álbumes de sus temas.',
    },
    {
        valor: 'personas',
        nombre: 'Personas',
        ayuda: 'Quiénes van a este lugar. Quien entra, entra como coordinador: el rol se cambia en Usuarios (el superadmin ve todo igual).',
    },
];

const actual = ref<Pestania>('albums');
const busqueda = ref('');
const guardando = ref(false);

// Lo tildado en cada pestaña, sin guardar todavía. Se rehace cuando el servidor manda lo guardado.
const marcados = reactive<Record<Pestania, Set<number>>>({
    albums: new Set(),
    carpetas: new Set(),
    playlists: new Set(),
    scripts: new Set(),
    personas: new Set(),
});

watch(
    () => props.elegidos,
    (e) => {
        for (const p of pestanias) {
            marcados[p.valor] = new Set(e[p.valor]);
        }
    },
    { immediate: true, deep: true },
);

watch(actual, () => (busqueda.value = ''));

const opciones = computed(() => props.opciones[actual.value]);

const filtradas = computed(() => {
    const q = busqueda.value.trim().toLocaleLowerCase('es');

    if (!q) {
        return opciones.value;
    }

    return opciones.value.filter((o) =>
        `${o.nombre} ${o.detalle ?? ''}`.toLocaleLowerCase('es').includes(q),
    );
});

const cambios = (p: Pestania) => {
    const guardado = new Set(props.elegidos[p]);
    const ahora = marcados[p];

    return (
        guardado.size !== ahora.size ||
        [...ahora].some((id) => !guardado.has(id))
    );
};

const alternar = (id: number, si: boolean) => {
    const s = new Set(marcados[actual.value]);
    if (si) {
        s.add(id);
    } else {
        s.delete(id);
    }
    marcados[actual.value] = s;
};

const todas = (si: boolean) => {
    const s = new Set(marcados[actual.value]);
    for (const o of filtradas.value) {
        if (si) {
            s.add(o.id);
        } else {
            s.delete(o.id);
        }
    }
    marcados[actual.value] = s;
};

const guardar = () => {
    guardando.value = true;
    router.put(
        LugaresController.habilitar.url({
            lugar: props.lugar.id,
            tipo: actual.value,
        }),
        { ids: [...marcados[actual.value]] },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (guardando.value = false),
        },
    );
};

// Renombrar y borrar el lugar.
const editando = ref(false);
const form = useForm({ nombre: '', tipo: 'centro' as TipoDeLugar });

const abrirEdicion = () => {
    form.defaults({ nombre: props.lugar.nombre, tipo: props.lugar.tipo });
    form.reset();
    form.clearErrors();
    errorDeLogo.value = '';
    editando.value = true;
};

// El logo se sube o se quita al momento, como la carátula de un álbum.
const inputLogo = ref<HTMLInputElement | null>(null);
const subiendoLogo = ref(false);
const errorDeLogo = ref('');

const subirLogo = (e: Event) => {
    const archivo = (e.target as HTMLInputElement).files?.[0];

    if (!archivo) {
        return;
    }

    errorDeLogo.value = '';
    router.post(
        LugaresController.subirLogo.url(props.lugar.id),
        { logo: archivo },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => (subiendoLogo.value = true),
            onFinish: () => {
                subiendoLogo.value = false;
                if (inputLogo.value) {
                    inputLogo.value.value = '';
                }
            },
            onError: (errores) => (errorDeLogo.value = errores.logo ?? ''),
        },
    );
};

const quitarLogo = () =>
    router.delete(LugaresController.quitarLogo.url(props.lugar.id), {
        preserveScroll: true,
        preserveState: true,
    });

const guardarLugar = () =>
    form.patch(LugaresController.update.url(props.lugar.id), {
        onSuccess: () => (editando.value = false),
    });

const borrar = async () => {
    if (
        await confirmar({
            titulo: `¿Borrar «${props.lugar.nombre}»?`,
            mensaje:
                'Sus personas dejan de ver lo que estaba habilitado acá. No se borra ningún álbum, playlist ni script.',
            accion: 'Borrar',
            peligro: true,
        })
    ) {
        router.delete(LugaresController.destroy.url(props.lugar.id));
    }
};
</script>

<template>
    <Head :title="lugar.nombre" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                <!-- Sin logo, el pin va al lado del título; con logo, el logo va grande abajo. -->
                <LogoDeLugar
                    v-if="!lugar.logo"
                    :lugar="lugar"
                    :alto="56"
                    class="rounded-md"
                />
                <div class="min-w-0">
                    <h1
                        class="flex flex-wrap items-center gap-2 text-xl font-semibold"
                    >
                        <span class="min-w-0 break-words">{{
                            lugar.nombre
                        }}</span>
                        <Badge variant="outline">{{
                            NOMBRE_DEL_TIPO[lugar.tipo]
                        }}</Badge>
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Qué se ve en este lugar y quiénes van.
                    </p>
                </div>
            </div>
            <div v-if="puedeEditarlo" class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    data-test="editar-lugar"
                    @click="abrirEdicion"
                >
                    <Pencil class="size-4" />
                    Editar
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    data-test="borrar-lugar"
                    @click="borrar"
                >
                    <Trash2 class="size-4" />
                    Borrar
                </Button>
            </div>
        </div>

        <!--
            Grande, con la forma del logo: hasta 224 px de alto (cuatro veces el
            que iba al lado del título) y 448 de ancho.
        -->
        <LogoDeLugar
            v-if="lugar.logo"
            :lugar="lugar"
            :alto="224"
            :ancho="448"
            class="rounded-lg"
            data-test="logo-grande"
        />

        <nav class="flex flex-wrap gap-1 border-b" aria-label="Qué mostrar">
            <button
                v-for="p in pestanias"
                :key="p.valor"
                type="button"
                class="-mb-px border-b-2 px-3 py-2 text-sm"
                :class="
                    actual === p.valor
                        ? 'border-primary font-medium'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :data-test="`pestania-${p.valor}`"
                @click="actual = p.valor"
            >
                {{ p.nombre }}
                <span class="text-xs text-muted-foreground"
                    >({{ marcados[p.valor].size }})</span
                >
                <span
                    v-if="cambios(p.valor)"
                    class="text-primary"
                    title="Hay cambios sin guardar"
                    >•</span
                >
            </button>
        </nav>

        <p class="text-sm text-muted-foreground">
            {{ pestanias.find((p) => p.valor === actual)?.ayuda }}
        </p>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-0 flex-1 basis-48">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="busqueda"
                    class="pl-8"
                    placeholder="Buscar…"
                    data-test="buscar-en-lugar"
                />
            </div>
            <Button
                variant="ghost"
                size="sm"
                data-test="tildar-todas"
                @click="todas(true)"
                >Todas</Button
            >
            <Button variant="ghost" size="sm" @click="todas(false)"
                >Ninguna</Button
            >
        </div>

        <p
            v-if="!opciones.length"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            No hay nada para elegir todavía.
        </p>

        <ul
            v-else
            class="max-h-[60vh] divide-y overflow-y-auto rounded-md border"
        >
            <li v-for="o in filtradas" :key="o.id">
                <label
                    class="flex cursor-pointer items-center gap-3 px-4 py-2 hover:bg-accent"
                >
                    <input
                        type="checkbox"
                        class="size-4 shrink-0 accent-primary"
                        :checked="marcados[actual].has(o.id)"
                        :data-test="`opcion-${actual}-${o.id}`"
                        @change="
                            alternar(
                                o.id,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm">{{
                            o.nombre
                        }}</span>
                        <span
                            v-if="o.detalle"
                            class="block truncate text-xs text-muted-foreground"
                            >{{ o.detalle }}</span
                        >
                    </span>
                </label>
            </li>
        </ul>

        <div
            class="sticky bottom-0 flex justify-end bg-background/90 py-2 backdrop-blur"
        >
            <Button
                :disabled="!cambios(actual) || guardando"
                data-test="guardar-pestania"
                @click="guardar"
            >
                Guardar
                {{
                    pestanias
                        .find((p) => p.valor === actual)
                        ?.nombre.toLowerCase()
                }}
            </Button>
        </div>
    </div>

    <Dialog v-model:open="editando">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>Editar lugar</DialogTitle>
                <DialogDescription
                    >El logo, el nombre y si es Centro o
                    Anexo.</DialogDescription
                >
            </DialogHeader>
            <div class="flex flex-wrap items-center gap-4">
                <div
                    class="flex min-h-24 min-w-24 shrink-0 items-center justify-center rounded-md border bg-muted/40 p-1"
                >
                    <LogoDeLugar :lugar="lugar" :alto="88" :ancho="240" />
                </div>
                <div class="space-y-1">
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="subiendoLogo"
                            data-test="subir-logo"
                            @click="inputLogo?.click()"
                        >
                            {{
                                subiendoLogo
                                    ? 'Subiendo…'
                                    : lugar.logo
                                      ? 'Cambiar logo'
                                      : 'Subir logo'
                            }}
                        </Button>
                        <Button
                            v-if="lugar.logo"
                            type="button"
                            variant="ghost"
                            size="sm"
                            data-test="quitar-logo"
                            @click="quitarLogo"
                            >Quitar</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        JPG, PNG o WebP, hasta 4 MB. Puede ser cuadrado o
                        apaisado; con fondo transparente queda mejor.
                    </p>
                    <InputError :message="errorDeLogo" />
                    <input
                        ref="inputLogo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="hidden"
                        data-test="input-logo"
                        @change="subirLogo"
                    />
                </div>
            </div>
            <form
                id="form-editar-lugar"
                class="space-y-4"
                @submit.prevent="guardarLugar"
            >
                <div class="grid gap-2">
                    <Label for="nombre-lugar">Nombre</Label>
                    <Input
                        id="nombre-lugar"
                        v-model="form.nombre"
                        required
                        maxlength="100"
                    />
                    <InputError :message="form.errors.nombre" />
                </div>
                <fieldset class="grid gap-2">
                    <legend class="mb-1 text-sm font-medium">Tipo</legend>
                    <label
                        v-for="(nombre, valor) in NOMBRE_DEL_TIPO"
                        :key="valor"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.tipo"
                            type="radio"
                            name="tipo-editar"
                            :value="valor"
                            class="size-4 accent-primary"
                        />
                        {{ nombre }}
                    </label>
                </fieldset>
            </form>
            <DialogFooter>
                <Button variant="ghost" @click="editando = false"
                    >Cancelar</Button
                >
                <Button
                    type="submit"
                    form="form-editar-lugar"
                    :disabled="form.processing"
                    >Guardar</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
