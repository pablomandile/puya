<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';
import { send as reenviar } from '@/routes/verification';
import { olvidarSesion } from '@/lib/cerrarSesion';

defineOptions({
    layout: {
        title: 'Confirmá tu email',
        description: '',
    },
});

defineProps<{
    email?: string | null;
    reenviado: boolean;
}>();

const form = useForm({});

const mandarOtro = () => form.post(reenviar.url());
</script>

<template>
    <Head title="Confirmá tu email" />

    <div class="space-y-3 text-center text-sm text-muted-foreground">
        <p data-test="confirmar-email">
            Te mandamos un enlace a
            <strong class="text-foreground">{{ email }}</strong>. Abrilo para
            confirmar que el email es tuyo.
        </p>
        <p>Después, un administrador tiene que habilitar tu cuenta.</p>
        <p
            v-if="reenviado"
            class="font-medium text-foreground"
            data-test="reenviado"
        >
            Te mandamos un enlace nuevo.
        </p>
    </div>

    <div class="flex flex-col gap-2">
        <Button
            variant="secondary"
            :disabled="form.processing"
            data-test="reenviar"
            @click="mandarOtro"
        >
            Mandármelo de nuevo
        </Button>

        <Button variant="ghost" as-child>
            <Link :href="logout()" as="button" @click="olvidarSesion()">
                Cerrar sesión
            </Link>
        </Button>
    </div>
</template>
