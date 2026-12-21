<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Cloud, FolderOpen, PlugZap, Trash2 } from '@lucide/vue';
import NubeController from '@/actions/App/Http/Controllers/Admin/NubeController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmar } from '@/composables/useConfirmar';

type Fuente = {
    id: number;
    nombre: string;
    tipo: 'rclone' | 'local';
    ruta: string;
    albums: number;
};

defineProps<{
    fuentes: Fuente[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Nube', href: NubeController.index() }],
    },
});

const form = useForm({
    nombre: 'OneDrive',
    tipo: 'rclone' as 'rclone' | 'local',
    ruta: 'onedrive:',
});

const agregar = () =>
    form.post(NubeController.store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });

const probar = (f: Fuente) =>
    router.post(NubeController.probar.url(f.id), {}, { preserveScroll: true });

const quitar = async (f: Fuente) => {
    if (
        await confirmar({
            titulo: `¿Quitar «${f.nombre}»?`,
            mensaje: f.albums
                ? `Sus ${f.albums} álbumes salen de la biblioteca y se borran sus copias en el servidor. En la nube no se borra nada.`
                : 'En la nube no se borra nada.',
            accion: 'Quitar',
            peligro: true,
        })
    ) {
        router.delete(NubeController.destroy.url(f.id), {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <Head title="Nube" />

    <div class="mx-auto w-full max-w-3xl space-y-8 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Nube</h1>
            <p class="text-sm text-muted-foreground">
                Conectá una carpeta de OneDrive y elegí qué CDs sumar a la
                biblioteca. Los MP3 se quedan en la nube y se traen al servidor
                cuando alguien los escucha.
            </p>
        </div>

        <ul v-if="fuentes.length" class="divide-y rounded-md border">
            <li
                v-for="f in fuentes"
                :key="f.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-3 p-4"
            >
                <Cloud class="size-5 shrink-0 text-muted-foreground" />
                <div class="min-w-0 flex-1 basis-48">
                    <p class="font-medium">{{ f.nombre }}</p>
                    <p class="truncate font-mono text-xs text-muted-foreground">
                        {{ f.ruta }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ f.albums }}
                        {{ f.albums === 1 ? 'álbum' : 'álbumes' }} en la
                        biblioteca
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button size="sm" as-child>
                        <Link :href="NubeController.explorar(f.id)">
                            <FolderOpen class="size-4" />
                            Explorar
                        </Link>
                    </Button>
                    <Button size="sm" variant="outline" @click="probar(f)">
                        <PlugZap class="size-4" />
                        Probar
                    </Button>
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-8 text-muted-foreground hover:text-destructive"
                        :aria-label="`Quitar ${f.nombre}`"
                        @click="quitar(f)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </li>
        </ul>

        <section class="space-y-4 rounded-md border p-4">
            <div>
                <h2 class="font-medium">Conectar una nube</h2>
                <p class="text-sm text-muted-foreground">
                    La conexión con OneDrive ya está autorizada en el servidor
                    (es la misma de dharmify): sólo hace falta la carpeta, como
                    <span class="font-mono">onedrive:Tarpa</span>. Con
                    <span class="font-mono">onedrive:</span> a secas se recorre
                    todo el OneDrive.
                </p>
            </div>

            <form class="space-y-4" @submit.prevent="agregar">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="nombre">Nombre</Label>
                        <Input id="nombre" v-model="form.nombre" required />
                        <InputError :message="form.errors.nombre" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="tipo">Tipo</Label>
                        <select
                            id="tipo"
                            v-model="form.tipo"
                            class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                        >
                            <option value="rclone">OneDrive (rclone)</option>
                            <option value="local">
                                Carpeta del disco (sólo desarrollo)
                            </option>
                        </select>
                        <InputError :message="form.errors.tipo" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="ruta">
                        {{
                            form.tipo === 'rclone'
                                ? 'Remoto y carpeta'
                                : 'Carpeta'
                        }}
                    </Label>
                    <Input
                        id="ruta"
                        v-model="form.ruta"
                        class="font-mono"
                        :placeholder="
                            form.tipo === 'rclone'
                                ? 'onedrive:Tarpa'
                                : 'C:/Users/…/OneDrive/Tarpa'
                        "
                        required
                    />
                    <InputError :message="form.errors.ruta" />
                </div>
                <div class="flex justify-end">
                    <Button type="submit" :disabled="form.processing">
                        Conectar
                    </Button>
                </div>
            </form>
        </section>
    </div>
</template>
