<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SubirController from '@/actions/App/Http/Controllers/Admin/SubirController';
import GrillaDeAlbumes from '@/components/catalogo/GrillaDeAlbumes.vue';
import { Button } from '@/components/ui/button';
import type { TarjetaAlbum } from '@/types/catalogo';

defineProps<{
    albums: TarjetaAlbum[];
}>();

const page = usePage();
// Subir CDs: el superadmin o el admin de un Centro.
const esAdmin = computed(() => page.props.auth.user?.esAdmin ?? false);
</script>

<template>
    <Head title="Álbumes" />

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

        <GrillaDeAlbumes v-else :albums="albums" />
    </div>
</template>
