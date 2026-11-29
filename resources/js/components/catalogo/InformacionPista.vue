<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PistaController from '@/actions/App/Http/Controllers/PistaController';
import Caratula from '@/components/Caratula.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { duracion, tamanio } from '@/lib/formato';
import type { AlbumDetalle, PistaDetalle } from '@/types/catalogo';

/**
 * «Información»: todo lo que se sabe de una pista, incluidos los tags crudos
 * del MP3. Un admin puede corregir los principales ahí mismo; la corrección
 * queda en la base y el archivo no se toca.
 */
const props = defineProps<{
    pista: PistaDetalle | null;
    album: AlbumDetalle;
    esAdmin: boolean;
}>();

const abierto = defineModel<boolean>('abierto', { required: true });

const editando = ref(false);

const form = useForm({
    titulo: '',
    interprete: '',
    compositor: '',
    numero: '' as string | number,
    disco: '' as string | number,
});

watch(
    () => [props.pista, abierto.value],
    () => {
        editando.value = false;
        form.clearErrors();

        if (props.pista) {
            form.defaults({
                titulo: props.pista.titulo,
                interprete: props.pista.interprete ?? '',
                compositor: props.pista.compositor ?? '',
                numero: props.pista.numero ?? '',
                disco: props.pista.disco ?? '',
            });
            form.reset();
        }
    },
    { immediate: true },
);

const guardar = () => {
    if (!props.pista) {
        return;
    }

    form.transform((d) => ({
        ...d,
        interprete: d.interprete || null,
        compositor: d.compositor || null,
        numero: d.numero === '' ? null : Number(d.numero),
        disco: d.disco === '' ? null : Number(d.disco),
    })).patch(PistaController.update.url(props.pista.id), {
        preserveScroll: true,
        onSuccess: () => {
            editando.value = false;
        },
    });
};

/** Los nombres de getID3 dichos en castellano. Lo que no está acá se muestra tal cual. */
const etiquetas: Record<string, string> = {
    title: 'Título',
    artist: 'Intérprete',
    band: 'Artista del álbum',
    album: 'Álbum',
    year: 'Año',
    recording_time: 'Fecha de grabación',
    genre: 'Género',
    track_number: 'Número de pista',
    part_of_a_set: 'Disco',
    totaltracks: 'Total de pistas',
    totaldiscs: 'Total de discos',
    composer: 'Compositor',
    lyricist: 'Letrista',
    conductor: 'Director',
    comment: 'Comentario',
    copyright_message: 'Copyright',
    publisher: 'Editorial',
    encoded_by: 'Codificado por',
    encoder_settings: 'Configuración del codificador',
    original_artist: 'Intérprete original',
    unsynchronised_lyric: 'Letra',
    text: 'Texto',
    bitrate: 'Bitrate',
    bitrate_mode: 'Modo de bitrate',
    sample_rate: 'Frecuencia de muestreo',
    channels: 'Canales',
    channelmode: 'Modo de canales',
    encoder: 'Codificador',
};

const nombresDeFormato: Record<string, string> = {
    id3v2: 'Tags ID3v2',
    id3v1: 'Tags ID3v1',
    ape: 'Tags APE',
    audio: 'Audio',
};

// Primero lo que vino en los tags, al final los datos técnicos del audio.
const ordenDeFormatos = ['id3v2', 'id3v1', 'ape', 'audio'];

const grupos = computed(() =>
    Object.entries(props.pista?.tags ?? {})
        .filter(([, tags]) => Object.keys(tags).length)
        .sort(
            ([a], [b]) =>
                (ordenDeFormatos.indexOf(a) + 1 || 99) -
                (ordenDeFormatos.indexOf(b) + 1 || 99),
        )
        .map(([formato, tags]) => ({
            nombre: nombresDeFormato[formato] ?? formato,
            filas: Object.entries(tags).map(([clave, valor]) => ({
                clave,
                etiqueta: etiquetas[clave] ?? clave,
                valor,
            })),
        })),
);
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogScrollContent v-if="pista" class="sm:max-w-xl">
            <DialogHeader>
                <div class="flex items-center gap-4">
                    <div class="w-20 shrink-0">
                        <Caratula :src="album.portada" :alt="album.titulo" />
                    </div>
                    <div class="min-w-0 text-left">
                        <DialogTitle class="truncate">{{
                            pista.titulo
                        }}</DialogTitle>
                        <DialogDescription class="truncate">
                            {{ pista.interprete ?? album.interprete }} ·
                            {{ album.titulo }}
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <form
                v-if="editando"
                class="space-y-4"
                data-test="editar-pista"
                @submit.prevent="guardar"
            >
                <div class="grid gap-2">
                    <Label for="titulo">Título</Label>
                    <Input id="titulo" v-model="form.titulo" required />
                    <InputError :message="form.errors.titulo" />
                </div>
                <div class="grid gap-2 sm:grid-cols-2 sm:gap-4">
                    <div class="grid gap-2">
                        <Label for="interprete">Intérprete</Label>
                        <Input id="interprete" v-model="form.interprete" />
                        <InputError :message="form.errors.interprete" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="compositor">Compositor</Label>
                        <Input id="compositor" v-model="form.compositor" />
                        <InputError :message="form.errors.compositor" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="numero">Número</Label>
                        <Input
                            id="numero"
                            v-model="form.numero"
                            type="number"
                            min="1"
                        />
                        <InputError :message="form.errors.numero" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="disco">Disco</Label>
                        <Input
                            id="disco"
                            v-model="form.disco"
                            type="number"
                            min="1"
                        />
                        <InputError :message="form.errors.disco" />
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    Se corrige en la biblioteca; el archivo MP3 queda como vino.
                </p>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="editando = false"
                    >
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        Guardar
                    </Button>
                </div>
            </form>

            <div v-else class="space-y-5 text-sm">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <dt class="text-muted-foreground">Álbum</dt>
                    <dd>{{ album.titulo }}</dd>
                    <dt class="text-muted-foreground">Intérprete</dt>
                    <dd>{{ pista.interprete ?? album.interprete ?? '—' }}</dd>
                    <template v-if="pista.compositor">
                        <dt class="text-muted-foreground">Compositor</dt>
                        <dd>{{ pista.compositor }}</dd>
                    </template>
                    <dt class="text-muted-foreground">Año</dt>
                    <dd>{{ pista.anio ?? album.anio ?? '—' }}</dd>
                    <template v-if="pista.genero ?? album.genero">
                        <dt class="text-muted-foreground">Género</dt>
                        <dd>{{ pista.genero ?? album.genero }}</dd>
                    </template>
                    <dt class="text-muted-foreground">Pista</dt>
                    <dd>
                        {{ pista.numero ?? '—'
                        }}<template v-if="pista.disco">
                            · disco {{ pista.disco }}</template
                        >
                    </dd>
                    <dt class="text-muted-foreground">Duración</dt>
                    <dd>{{ duracion(pista.duracion) }}</dd>
                    <dt class="text-muted-foreground">Archivo</dt>
                    <dd class="break-all">
                        {{ pista.nombreOriginal }} ·
                        {{ tamanio(pista.tamanio) }}
                        <template v-if="pista.bitrate">
                            · {{ pista.bitrate }} kbps</template
                        >
                    </dd>
                </dl>

                <p v-if="pista.editada" class="text-xs text-muted-foreground">
                    Un administrador corrigió los datos de esta pista. Abajo
                    están los tags tal como vinieron en el MP3.
                </p>

                <section
                    v-for="g in grupos"
                    :key="g.nombre"
                    class="space-y-1.5"
                >
                    <h3
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        {{ g.nombre }}
                    </h3>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-md bg-muted/50 p-3"
                    >
                        <template v-for="f in g.filas" :key="f.clave">
                            <dt class="text-muted-foreground" :title="f.clave">
                                {{ f.etiqueta }}
                            </dt>
                            <dd class="wrap-break-word whitespace-pre-line">
                                {{ f.valor }}
                            </dd>
                        </template>
                    </dl>
                </section>

                <div v-if="esAdmin" class="flex justify-end">
                    <Button variant="outline" @click="editando = true">
                        Corregir datos
                    </Button>
                </div>
            </div>
        </DialogScrollContent>
    </Dialog>
</template>
