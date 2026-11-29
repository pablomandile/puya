<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { espera, logout } from '@/routes';

defineOptions({
    layout: {
        title: 'Tu cuenta está en revisión',
        description: '',
    },
});

defineProps<{
    bloqueado: boolean;
}>();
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
                Ya entraste con Google. Ahora un administrador tiene que
                habilitar tu cuenta para que puedas escuchar.
            </p>
            <p>Cuando lo haga, volvé a esta página.</p>
        </template>
    </div>

    <div class="flex flex-col gap-2">
        <Button
            v-if="!bloqueado"
            variant="secondary"
            @click="router.visit(espera())"
        >
            Ya me habilitaron
        </Button>

        <Button variant="ghost" as-child>
            <Link :href="logout()" as="button" @click="router.flushAll()">
                Cerrar sesión
            </Link>
        </Button>
    </div>
</template>
