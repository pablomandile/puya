<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Caratula from '@/components/Caratula.vue';
import { Badge } from '@/components/ui/badge';
import { useArrastrarAPlaylist } from '@/composables/useArrastrarAPlaylist';
import { conMouse } from '@/composables/useSeleccion';
import { show as verAlbum } from '@/routes/albums';
import type { TarjetaAlbum } from '@/types/catalogo';

withDefaults(
    defineProps<{
        albums: TarjetaAlbum[];
        /** En Intérpretes ya se sabe quién es: se muestra el año. */
        mostrarAnio?: boolean;
    }>(),
    { mostrarAnio: false },
);

const page = usePage();
const esSuperadmin = computed(
    () => page.props.auth.user?.esSuperadmin ?? false,
);

/** En la compu, una tarjeta se arrastra sobre una playlist: el álbum entero. */
const { empezar, terminar } = useArrastrarAPlaylist();
const arrastrable = conMouse();

const arrastrar = (e: DragEvent, a: TarjetaAlbum) =>
    arrastrable && empezar(e, { album: a.id, titulo: a.titulo });
</script>

<template>
    <ul
        class="grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6"
    >
        <li v-for="a in albums" :key="a.id" class="min-w-0">
            <Link
                :href="verAlbum(a.id)"
                class="group block space-y-2"
                :draggable="arrastrable"
                :data-test="`album-${a.id}`"
                @dragstart="arrastrar($event, a)"
                @dragend="terminar"
            >
                <div class="transition-transform group-hover:scale-[1.02]">
                    <Caratula :src="a.portada" :alt="a.titulo" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium" :title="a.titulo">
                        {{ a.titulo }}
                    </p>
                    <p
                        v-if="mostrarAnio"
                        class="truncate text-sm text-muted-foreground"
                    >
                        {{ a.anio ?? '' }}
                    </p>
                    <p
                        v-else
                        class="truncate text-sm text-muted-foreground"
                        :title="a.interprete ?? ''"
                    >
                        {{ a.interprete ?? 'Intérprete desconocido' }}
                    </p>
                    <Badge
                        v-if="esSuperadmin && a.revisar"
                        variant="outline"
                        class="mt-1"
                    >
                        Revisar tags
                    </Badge>
                </div>
            </Link>
        </li>
    </ul>
</template>
