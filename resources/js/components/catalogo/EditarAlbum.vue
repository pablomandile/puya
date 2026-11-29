<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AlbumController from '@/actions/App/Http/Controllers/AlbumController';
import Caratula from '@/components/Caratula.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AlbumDetalle } from '@/types/catalogo';

const props = defineProps<{
    album: AlbumDetalle;
}>();

const abierto = defineModel<boolean>('abierto', { required: true });

const form = useForm({
    titulo: '',
    interprete: '',
    anio: '' as string | number,
    genero: '',
});

watch(
    abierto,
    (si) => {
        if (!si) {
            return;
        }

        form.clearErrors();
        form.defaults({
            titulo: props.album.titulo,
            interprete: props.album.interprete ?? '',
            anio: props.album.anio ?? '',
            genero: props.album.genero ?? '',
        });
        form.reset();
        errorDeImagen.value = '';
    },
    { immediate: true },
);

const guardar = () =>
    form
        .transform((d) => ({
            ...d,
            interprete: d.interprete || null,
            genero: d.genero || null,
            anio: d.anio === '' ? null : Number(d.anio),
        }))
        .patch(AlbumController.update.url(props.album.id), {
            preserveScroll: true,
            onSuccess: () => {
                abierto.value = false;
            },
        });

const inputImagen = ref<HTMLInputElement | null>(null);
const subiendoImagen = ref(false);
const errorDeImagen = ref('');

const cambiarCaratula = (e: Event) => {
    const archivo = (e.target as HTMLInputElement).files?.[0];

    if (!archivo) {
        return;
    }

    errorDeImagen.value = '';
    router.post(
        AlbumController.subirPortada.url(props.album.id),
        { imagen: archivo },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => (subiendoImagen.value = true),
            onFinish: () => {
                subiendoImagen.value = false;

                if (inputImagen.value) {
                    inputImagen.value.value = '';
                }
            },
            onError: (errores) => (errorDeImagen.value = errores.imagen ?? ''),
        },
    );
};
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogScrollContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Editar álbum</DialogTitle>
                <DialogDescription>
                    Corrige los datos en la biblioteca; los MP3 quedan como
                    vinieron.
                </DialogDescription>
            </DialogHeader>

            <div class="flex items-center gap-4">
                <div class="w-24 shrink-0">
                    <Caratula :src="album.portada" :alt="album.titulo" />
                </div>
                <div class="space-y-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="subiendoImagen"
                        @click="inputImagen?.click()"
                    >
                        {{ subiendoImagen ? 'Subiendo…' : 'Cambiar carátula' }}
                    </Button>
                    <p class="text-xs text-muted-foreground">
                        JPG, PNG o WebP, hasta 8 MB.
                    </p>
                    <InputError :message="errorDeImagen" />
                </div>
                <input
                    ref="inputImagen"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="hidden"
                    @change="cambiarCaratula"
                />
            </div>

            <form class="space-y-4" @submit.prevent="guardar">
                <div class="grid gap-2">
                    <Label for="album-titulo">Título</Label>
                    <Input id="album-titulo" v-model="form.titulo" required />
                    <InputError :message="form.errors.titulo" />
                </div>
                <div class="grid gap-2">
                    <Label for="album-interprete">Intérprete</Label>
                    <Input id="album-interprete" v-model="form.interprete" />
                    <InputError :message="form.errors.interprete" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="album-anio">Año</Label>
                        <Input
                            id="album-anio"
                            v-model="form.anio"
                            type="number"
                            min="1800"
                            max="2100"
                        />
                        <InputError :message="form.errors.anio" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="album-genero">Género</Label>
                        <Input id="album-genero" v-model="form.genero" />
                        <InputError :message="form.errors.genero" />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="abierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        Guardar
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
