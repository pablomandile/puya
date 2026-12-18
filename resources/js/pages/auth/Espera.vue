<script setup lang="ts">
import LinkManual from '@/components/LinkManual.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import ElegirLugares from '@/components/lugares/ElegirLugares.vue';
import { Button } from '@/components/ui/button';
import { espera, logout } from '@/routes';
import { lugares as guardarLugares } from '@/routes/espera';
import type { Lugar } from '@/types/lugares';
import { olvidarSesion } from '@/lib/cerrarSesion';

defineOptions({
    layout: {
        title: 'Tu cuenta está en revisión',
        description: '',
    },
});

const props = defineProps<{
    bloqueado: boolean;
    lugares: Lugar[];
    misLugares: number[];
}>();

const form = useForm({ lugares: [...props.misLugares] });

const cambiaron = computed(
    () =>
        form.lugares.length !== props.misLugares.length ||
        form.lugares.some((id) => !props.misLugares.includes(id)),
);

const guardar = () =>
    form.put(guardarLugares.url(), {
        preserveScroll: true,
        onSuccess: () => form.defaults({ lugares: [...form.lugares] }),
    });
</script>

<template>
    <Head title="En revisión" />

    <div class="space-y-3 text-center text-sm text-muted-foreground">
        <template v-if="bloqueado">
            <p data-test="cuenta-bloqueada">
                Un administrador suspendió tu acceso a Puya.
            </p>
            <p>Si creés que es un error, escribile a quien te dio el acceso.</p>
        </template>

        <template v-else>
            <p data-test="cuenta-pendiente">
                Ya tenés cuenta. Ahora un administrador tiene que habilitarla
                para que puedas escuchar.
            </p>
            <p>Cuando lo haga, volvé a esta página.</p>
        </template>
    </div>

    <!--
        Quien entró con Google no pasó por el registro: elige sus lugares acá. El
        administrador los ve al aprobarlo y los puede corregir.
    -->
    <form
        v-if="!bloqueado && lugares.length"
        class="space-y-3 rounded-md border border-border p-4"
        data-test="espera-lugares"
        @submit.prevent="guardar"
    >
        <p class="text-sm font-medium">¿A qué lugares vas?</p>
        <ElegirLugares v-model="form.lugares" :lugares="lugares" />
        <InputError :message="form.errors.lugares" />
        <Button
            type="submit"
            size="sm"
            class="w-full"
            :disabled="!cambiaron || form.processing"
            data-test="espera-guardar-lugares"
        >
            Guardar mis lugares
        </Button>
    </form>

    <div class="flex flex-col gap-2">
        <Button
            v-if="!bloqueado"
            variant="secondary"
            @click="router.visit(espera())"
        >
            Ya me habilitaron
        </Button>

        <Button variant="ghost" as-child>
            <Link :href="logout()" as="button" @click="olvidarSesion()">
                Cerrar sesión
            </Link>
        </Button>

        <LinkManual />
    </div>
</template>
