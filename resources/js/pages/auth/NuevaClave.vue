<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update as guardarClave } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Elegí una contraseña nueva',
        description: '',
    },
});

const props = defineProps<{
    email: string;
    token: string;
}>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const guardar = () =>
    form.post(guardarClave.url(), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <Head title="Contraseña nueva" />

    <form class="flex flex-col gap-4" @submit.prevent="guardar">
        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                readonly
                autocomplete="email"
            />
            <InputError :message="form.errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="password">Contraseña nueva</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                required
                autofocus
                autocomplete="new-password"
                data-test="nueva-password"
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
                data-test="nueva-password2"
            />
        </div>

        <Button
            type="submit"
            :disabled="form.processing"
            data-test="nueva-guardar"
        >
            Guardar y entrar
        </Button>
    </form>
</template>
