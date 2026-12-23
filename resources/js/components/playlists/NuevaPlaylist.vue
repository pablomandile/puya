<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CarpetaController from '@/actions/App/Http/Controllers/CarpetaController';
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
 * Crear una playlist o una carpeta. Desde la barra lateral nace vacía y se
 * abre; desde el menú de un tema o un álbum nace con esos temas y se queda
 * donde estaba; desde una carpeta, nace adentro. Hay uno solo en toda la app,
 * en el layout: se abre con useNuevaPlaylist().
 */
const {
    abierta: abierto,
    pistas,
    items,
    pausas,
    esCarpeta,
    esGrupo,
    carpeta,
} = useNuevaPlaylist();

/** «con estos 3 temas», «con estos 2 temas y 1 pausa». */
const conQue = computed(() => {
    if (items.value.length) {
        const temas = items.value.length - pausas.value;
        const partes = [];

        if (temas > 0) {
            partes.push(temas === 1 ? '1 tema' : `${temas} temas`);
        }

        if (pausas.value > 0) {
            partes.push(
                pausas.value === 1 ? '1 pausa' : `${pausas.value} pausas`,
            );
        }

        return items.value.length === 1
            ? pausas.value
                ? 'esta pausa'
                : 'este tema'
            : `estos ${partes.join(' y ')}`;
    }

    return pistas.value.length === 1
        ? 'este tema'
        : `estos ${pistas.value.length} temas`;
});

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

    const url = esCarpeta.value
        ? CarpetaController.store.url()
        : PlaylistController.store.url();
    const datos = esCarpeta.value
        ? { nombre: nombre.value }
        : {
              nombre: nombre.value,
              pistas: pistas.value,
              items: items.value,
              carpeta_id: carpeta.value?.id ?? null,
              grupo: esGrupo.value,
          };

    router.post(url, datos, {
        preserveScroll: true,
        preserveState: true,
        // Si vuelve a la misma página, sólo cambia la barra lateral. Si
        // va a la playlist nueva (otro componente), Inertia la trae entera.
        only: ['playlists', 'carpetas'],
        onSuccess: () => (abierto.value = false),
        onError: (e) => (error.value = e.nombre ?? e.pistas ?? e.items ?? ''),
        onFinish: () => (enviando.value = false),
    });
};
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="crear">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            esCarpeta
                                ? 'Nueva carpeta'
                                : esGrupo
                                  ? 'Nuevo grupo'
                                  : 'Nueva playlist'
                        }}
                    </DialogTitle>
                    <DialogDescription v-if="esCarpeta">
                        Una carpeta agrupa playlists, como «Retiro de enero» con
                        sus sesiones. Hasta que un admin la habilite en un
                        lugar, la ven solo vos y el superadmin.
                    </DialogDescription>
                    <DialogDescription v-else-if="esGrupo">
                        Un grupo es como una playlist que se inserta en otras:
                        se copia entero, en un bloque con su nombre que se mueve
                        junto.
                        <template v-if="pistas.length || items.length">
                            Se crea con {{ conQue }}.
                        </template>
                        Hasta que un admin lo habilite en un lugar, lo ven solo
                        vos y el superadmin.
                    </DialogDescription>
                    <DialogDescription v-else-if="carpeta">
                        Va adentro de «{{ carpeta.nombre }}» y se ve donde se ve
                        la carpeta.
                    </DialogDescription>
                    <DialogDescription v-else>
                        <template v-if="pistas.length || items.length">
                            Se crea con {{ conQue }}.
                        </template>
                        <template v-else>
                            Después le agregás temas desde un álbum o desde
                            Canciones.
                        </template>
                        Hasta que un admin la habilite en un lugar, la ven solo
                        vos y el superadmin.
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
