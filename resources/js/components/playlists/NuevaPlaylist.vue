<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PlaylistController from '@/actions/App/Http/Controllers/PlaylistController';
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
import { useNuevaPlaylist } from '@/composables/useNuevaPlaylist';

/**
 * Crear una playlist. Desde la barra lateral nace vacía y se abre; desde el
 * menú de un tema o un álbum nace con esos temas y se queda donde estaba.
 * Hay una sola en toda la app, en el layout: se abre con useNuevaPlaylist().
 */
const { abierta: abierto, pistas } = useNuevaPlaylist();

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
        PlaylistController.store.url(),
        { nombre: nombre.value, pistas: pistas.value },
        {
            preserveScroll: true,
            preserveState: true,
            // Si vuelve a la misma página, sólo cambia la barra lateral. Si
            // va a la playlist nueva (otro componente), Inertia la trae entera.
            only: ['playlists'],
            onSuccess: () => (abierto.value = false),
            onError: (e) => (error.value = e.nombre ?? e.pistas ?? ''),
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
                    <DialogTitle>Nueva playlist</DialogTitle>
                    <DialogDescription>
                        <template v-if="pistas.length">
                            Se crea con
                            {{
                                pistas.length === 1
                                    ? 'este tema'
                                    : `estos ${pistas.length} temas`
                            }}.
                        </template>
                        <template v-else>
                            Después le agregás temas desde un álbum o desde
                            Canciones.
                        </template>
                        Todos la pueden ver y escuchar; sólo vos (y los admins)
                        la pueden cambiar.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-2">
                    <Label for="nombre-playlist">Nombre</Label>
                    <Input
                        id="nombre-playlist"
                        v-model="nombre"
                        v-focus
                        maxlength="100"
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
