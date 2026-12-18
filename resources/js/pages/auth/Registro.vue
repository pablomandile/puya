<script setup lang="ts">
import LinkManual from '@/components/LinkManual.vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import ElegirLugares from '@/components/lugares/ElegirLugares.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import registerRoutes from '@/routes/register';
import type { Lugar } from '@/types/lugares';

defineOptions({
    layout: {
        title: 'Creá tu cuenta',
        description:
            'Después de confirmar tu email, un administrador la habilita.',
    },
});

defineProps<{
    googleConfigurado: boolean;
    lugares: Lugar[];
}>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    lugares: [] as number[],
});

const crear = () =>
    form.post(registerRoutes.store.url(), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <Head title="Crear cuenta" />

    <form
        class="flex flex-col gap-4"
        data-test="form-registro"
        @submit.prevent="crear"
    >
        <div class="grid gap-2">
            <Label for="name">Nombre y apellido</Label>
            <Input
                id="name"
                v-model="form.name"
                required
                autofocus
                autocomplete="name"
                data-test="registro-nombre"
            />
            <InputError :message="form.errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                required
                autocomplete="email"
                data-test="registro-email"
            />
            <InputError :message="form.errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="password">Contraseña</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                required
                autocomplete="new-password"
                data-test="registro-password"
            />
            <InputError :message="form.errors.password" />
        </div>

        <div class="grid gap-2">
            <Label for="password_confirmation">Repetila</Label>
            <Input
                id="password_confirmation"
                v-model="form.password_confirmation"
                type="password"
                required
                autocomplete="new-password"
                data-test="registro-password2"
            />
        </div>

        <div v-if="lugares.length" class="grid gap-2">
            <span class="text-sm font-medium">¿A qué lugares vas?</span>
            <ElegirLugares v-model="form.lugares" :lugares="lugares" />
            <InputError :message="form.errors.lugares" />
        </div>

        <Button
            type="submit"
            :disabled="form.processing"
            data-test="registro-crear"
        >
            Crear cuenta
        </Button>
    </form>

    <p class="text-center text-sm text-muted-foreground">
        ¿Ya tenés cuenta?
        <TextLink :href="login()">Entrá</TextLink>
        <template v-if="googleConfigurado"> (también con Google)</template>
    </p>

    <LinkManual />
</template>
