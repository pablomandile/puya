<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { ref } from 'vue';
import LugarActualController from '@/actions/App/Http/Controllers/LugarActualController';
import LogoDeLugar from '@/components/lugares/LogoDeLugar.vue';
import type { Lugar } from '@/types/lugares';
import { NOMBRE_DEL_TIPO } from '@/types/lugares';

type Rol = 'coordinador' | 'editor' | 'admin';

/**
 * «¿Dónde estás hoy?»: quien va a varios lugares dice en cuál está, y toma
 * el rol que tiene ahí (en un Anexo, siempre coordinador). Ve lo de ese lugar.
 */
const props = defineProps<{
    lugares: (Lugar & { rol: Rol })[];
    actual: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: '¿Dónde estás?',
                href: LugarActualController.elegir(),
            },
        ],
    },
});

const NOMBRE_DEL_ROL: Record<Rol, string> = {
    coordinador: 'Coordinador',
    editor: 'Editor',
    admin: 'Admin',
};

const eligiendo = ref<number | null>(null);

const elegir = (id: number) => {
    eligiendo.value = id;
    router.put(
        LugarActualController.establecer.url(),
        { lugar: id },
        { onFinish: () => (eligiendo.value = null) },
    );
};

const esElActual = (id: number) => props.actual === id;
</script>

<template>
    <Head title="¿Dónde estás?" />

    <div class="mx-auto w-full max-w-xl space-y-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">¿Dónde estás hoy?</h1>
            <p class="text-sm text-muted-foreground">
                Vas a ver lo de ese lugar, con el rol que tenés ahí. Lo podés
                cambiar cuando quieras desde el menú.
            </p>
        </div>

        <ul class="space-y-2">
            <li v-for="l in lugares" :key="l.id">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-md border p-4 text-left transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60"
                    :class="esElActual(l.id) && 'border-primary'"
                    :disabled="eligiendo !== null"
                    :aria-current="esElActual(l.id) ? 'true' : undefined"
                    :data-test="`elegir-lugar-${l.id}`"
                    @click="elegir(l.id)"
                >
                    <LogoDeLugar :lugar="l" :alto="40" :ancho="96" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">{{
                            l.nombre
                        }}</span>
                        <span class="block text-sm text-muted-foreground">
                            {{ NOMBRE_DEL_TIPO[l.tipo] }} ·
                            {{ NOMBRE_DEL_ROL[l.rol] }}
                        </span>
                    </span>
                    <Check
                        v-if="esElActual(l.id)"
                        class="size-5 shrink-0 text-primary"
                        aria-label="Estás acá"
                    />
                </button>
            </li>
        </ul>
    </div>
</template>
