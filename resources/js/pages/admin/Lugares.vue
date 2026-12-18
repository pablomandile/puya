<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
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

type FilaDeLugar = {
    id: number;
    nombre: string;
    tipo: TipoDeLugar;
    logo: string | null;
    personas: number;
    albums: number;
    carpetas: number;
    playlists: number;
    scripts: number;
};

defineProps<{
    lugares: FilaDeLugar[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lugares', href: LugaresController.index() }],
    },
});

const creando = ref(false);
const form = useForm({ nombre: '', tipo: 'centro' as TipoDeLugar });

const abrir = () => {
    form.reset();
    form.clearErrors();
    creando.value = true;
};

const crear = () =>
    form.post(LugaresController.store.url(), {
        onSuccess: () => (creando.value = false),
    });

const cuenta = (n: number, uno: string, varios: string) =>
    `${n} ${n === 1 ? uno : varios}`;
</script>

<template>
    <Head title="Lugares" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Lugares</h1>
                <p class="text-sm text-muted-foreground">
                    Los Centros y Anexos. Cada persona ve los álbumes, playlists
                    y scripts habilitados en sus lugares.
                </p>
            </div>
            <Button data-test="nuevo-lugar" @click="abrir">
                <Plus class="size-4" />
                Nuevo lugar
            </Button>
        </div>

        <p
            v-if="!lugares.length"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Todavía no hay lugares. Mientras no haya, solo el superadmin ve la
            biblioteca.
        </p>

        <ul v-else class="divide-y rounded-md border">
            <li v-for="l in lugares" :key="l.id">
                <Link
                    :href="LugaresController.show(l.id)"
                    class="flex items-center gap-4 py-[3px] pr-4 pl-3 hover:bg-accent"
                    :data-test="`lugar-fila-${l.id}`"
                >
                    <!--
                        El logo llena el alto de la fila (a 3 px del borde de
                        arriba y del de abajo) y toma su forma, hasta 160 px de ancho.
                    -->
                    <LogoDeLugar
                        :lugar="l"
                        :alto="48"
                        :ancho="160"
                        class="rounded-md"
                    />
                    <div
                        class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1"
                    >
                        <span class="min-w-0 flex-1 truncate font-medium">{{
                            l.nombre
                        }}</span>
                        <Badge variant="outline">{{
                            NOMBRE_DEL_TIPO[l.tipo]
                        }}</Badge>
                        <span
                            class="w-full text-xs text-muted-foreground sm:w-auto"
                        >
                            {{ cuenta(l.personas, 'persona', 'personas') }} ·
                            {{ cuenta(l.albums, 'álbum', 'álbumes') }} ·
                            <template v-if="l.carpetas"
                                >{{ cuenta(l.carpetas, 'carpeta', 'carpetas') }}
                                ·
                            </template>
                            {{ cuenta(l.playlists, 'playlist', 'playlists') }} ·
                            {{ cuenta(l.scripts, 'script', 'scripts') }}
                        </span>
                    </div>
                </Link>
            </li>
        </ul>
    </div>

    <Dialog v-model:open="creando">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>Nuevo lugar</DialogTitle>
                <DialogDescription
                    >Después elegís qué se ve ahí y quiénes
                    van.</DialogDescription
                >
            </DialogHeader>
            <form id="form-lugar" class="space-y-4" @submit.prevent="crear">
                <div class="grid gap-2">
                    <Label for="nombre">Nombre</Label>
                    <Input
                        id="nombre"
                        v-model="form.nombre"
                        required
                        maxlength="100"
                        placeholder="Ej.: Centro Palermo"
                        data-test="lugar-nombre"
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
                            name="tipo"
                            :value="valor"
                            class="size-4 accent-primary"
                        />
                        {{ nombre }}
                    </label>
                </fieldset>
            </form>
            <DialogFooter>
                <Button variant="ghost" @click="creando = false"
                    >Cancelar</Button
                >
                <Button
                    type="submit"
                    form="form-lugar"
                    :disabled="form.processing"
                    data-test="crear-lugar"
                    >Crear</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
