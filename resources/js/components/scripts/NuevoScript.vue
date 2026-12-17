<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ScriptController from '@/actions/App/Http/Controllers/ScriptController';
import InputError from '@/components/InputError.vue';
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
import { useScripts } from '@/composables/useScripts';

/** Crear un script vacío. Uno solo para toda la app, en el layout. */
const { nuevoAbierto: abierto } = useScripts();

const nombre = ref('');
const error = ref('');
const enviando = ref(false);

watch(abierto, (a) => {
    if (a) {
        nombre.value = '';
        error.value = '';
    }
});

const crear = () => {
    enviando.value = true;

    router.post(
        ScriptController.store.url(),
        { nombre: nombre.value },
        {
            onSuccess: () => (abierto.value = false),
            onError: (e) => (error.value = e.nombre ?? ''),
            onFinish: () => (enviando.value = false),
        },
    );
};
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="crear">
                <DialogHeader>
                    <DialogTitle>Nuevo script</DialogTitle>
                    <DialogDescription>
                        Después arrastrá playlists sobre su nombre en el menú, o
                        usá «Agregar playlist…» en el script.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-2">
                    <Label for="nombre-script">Nombre</Label>
                    <Input
                        id="nombre-script"
                        v-model="nombre"
                        v-focus
                        maxlength="150"
                        required
                        autocomplete="off"
                    />
                    <InputError :message="error" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="abierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        :disabled="enviando || !nombre.trim()"
                    >
                        Crear
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
