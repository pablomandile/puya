<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import Caratula from '@/components/Caratula.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { show as verAlbum } from '@/routes/albums';

type AlbumDeLaGrilla = {
    id: number;
    titulo: string;
    interprete: string | null;
    anio: number | null;
    portada: string | null;
    pistas: number;
    revisar: boolean;
};

defineProps<{
    albums: AlbumDeLaGrilla[];
}>();

const page = usePage();
const esAdmin = computed(() => page.props.auth.user?.esAdmin ?? false);
</script>

<template>
    <Head title="Biblioteca" />

    <div class="space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h1 class="text-xl font-semibold">Álbumes</h1>
            <p v-if="albums.length" class="text-sm text-muted-foreground">
                {{ albums.length }}
                {{ albums.length === 1 ? 'álbum' : 'álbumes' }}
            </p>
        </div>

        <div
            v-if="!albums.length"
            class="rounded-md border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            <p>Todavía no hay álbumes en la biblioteca.</p>
            <Button v-if="esAdmin" class="mt-4" as-child>
                <Link :href="SubirController.index()">Subir el primer CD</Link>
            </Button>
        </div>

        <ul
            v-else
            class="grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6"
        >
            <li v-for="a in albums" :key="a.id">
                <Link
                    :href="verAlbum(a.id)"
                    class="group block space-y-2"
                    :data-test="`album-${a.id}`"
                >
                    <div class="transition-transform group-hover:scale-[1.02]">
                        <Caratula :src="a.portada" :alt="a.titulo" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="truncate text-sm font-medium"
                            :title="a.titulo"
                        >
                            {{ a.titulo }}
                        </p>
                        <p
                            class="truncate text-sm text-muted-foreground"
                            :title="a.interprete ?? ''"
                        >
                            {{ a.interprete ?? 'Intérprete desconocido' }}
                        </p>
                        <Badge
                            v-if="esAdmin && a.revisar"
                            variant="outline"
                            class="mt-1"
                        >
                            Revisar tags
                        </Badge>
                    </div>
                </Link>
            </li>
        </ul>
    </div>
</template>
