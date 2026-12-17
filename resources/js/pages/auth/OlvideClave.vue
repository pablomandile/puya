<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { email as mandarLink } from '@/routes/password';

defineOptions({
    layout: {
        title: '¿Te olvidaste la contraseña?',
        description:
            'Te mandamos por email un enlace para poner una nueva. Sirve también si siempre entraste con Google y querés tener una.',
    },
});

defineProps<{
    aviso?: string | null;
}>();

const form = useForm({ email: '' });

const pedir = () => form.post(mandarLink.url());
</script>

<template>
    <Head title="Olvidé mi contraseña" />

    <div
        v-if="aviso"
        class="rounded-md border border-border bg-muted px-4 py-3 text-sm"
        data-test="aviso-enlace"
    >
        {{ aviso }}
    </div>

    <form class="flex flex-col gap-4" @submit.prevent="pedir">
        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                required
                autofocus
                autocomplete="email"
                data-test="olvide-email"
            />
            <InputError :message="form.errors.email" />
        </div>

        <Button
            type="submit"
            :disabled="form.processing"
            data-test="olvide-enviar"
        >
            Mandarme el enlace
        </Button>
    </form>

    <p class="text-center text-sm text-muted-foreground">
        <TextLink :href="login()">Volver a entrar</TextLink>
    </p>
</template>
