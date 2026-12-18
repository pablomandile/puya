<script setup lang="ts">
import LinkManual from '@/components/LinkManual.vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { register } from '@/routes';
import loginRoutes from '@/routes/login';
import { request as olvideMiClave } from '@/routes/password';

// Ruta literal y no un helper de Wayfinder: es el href de un <a> que sale del
// sitio hacia Google, no el destino de una visita de Inertia.
const ingresarConGoogle = '/auth/google/redirect';

defineOptions({
    layout: {
        title: 'Entrá a Puya',
        description: 'La biblioteca de música de la editorial',
    },
});

defineProps<{
    errorDeIngreso?: string | null;
    googleConfigurado: boolean;
    /** Después de poner una contraseña nueva, por ejemplo. */
    aviso?: string | null;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const entrar = () =>
    form.post(loginRoutes.store.url(), {
        onFinish: () => form.reset('password'),
    });
</script>

<template>
    <Head title="Ingresar" />

    <!--
        Por qué rebotó el ingreso. Va en línea y se queda en pantalla: un toast de
        tres segundos se pierde justo cuando hace falta leerlo.
    -->
    <div
        v-if="errorDeIngreso"
        class="rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
        data-test="error-de-ingreso"
    >
        {{ errorDeIngreso }}
    </div>

    <div
        v-if="aviso"
        class="rounded-md border border-border bg-muted px-4 py-3 text-sm"
        data-test="aviso-login"
    >
        {{ aviso }}
    </div>

    <form
        class="flex flex-col gap-4"
        data-test="form-login"
        @submit.prevent="entrar"
    >
        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                name="email"
                required
                autofocus
                autocomplete="email"
                data-test="login-email"
            />
            <InputError :message="form.errors.email" />
        </div>

        <div class="grid gap-2">
            <div class="flex items-center justify-between gap-2">
                <Label for="password">Contraseña</Label>
                <TextLink
                    :href="olvideMiClave()"
                    class="text-xs"
                    data-test="olvide-clave"
                >
                    ¿Te la olvidaste?
                </TextLink>
            </div>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                data-test="login-password"
            />
            <InputError :message="form.errors.password" />
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input
                v-model="form.remember"
                type="checkbox"
                class="size-4 accent-primary"
            />
            Recordarme en este dispositivo
        </label>

        <Button
            type="submit"
            :disabled="form.processing"
            data-test="login-entrar"
        >
            Entrar
        </Button>
    </form>

    <template v-if="googleConfigurado">
        <div class="flex items-center gap-3 text-xs text-muted-foreground">
            <span class="h-px flex-1 bg-border" />
            o
            <span class="h-px flex-1 bg-border" />
        </div>

        <!--
            Un <a> y no un <Link> de Inertia a propósito: OAuth necesita una
            navegación real hacia Google. Un visit de Inertia lo pediría por XHR y la
            redirección a accounts.google.com moriría en el camino.
        -->
        <a
            :href="ingresarConGoogle"
            class="flex w-full items-center justify-center gap-3 rounded-md border border-border bg-card px-4 py-2.5 text-sm font-medium transition-colors hover:bg-accent hover:text-accent-foreground"
            data-test="google-login"
        >
            <svg class="size-5" viewBox="0 0 24 24" aria-hidden="true">
                <path
                    fill="#4285F4"
                    d="M23.5 12.27c0-.79-.07-1.54-.2-2.27H12v4.51h6.47a5.53 5.53 0 0 1-2.4 3.63v3h3.87c2.26-2.09 3.56-5.17 3.56-8.87Z"
                />
                <path
                    fill="#34A853"
                    d="M12 24c3.24 0 5.96-1.08 7.94-2.91l-3.87-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.28v3.09A12 12 0 0 0 12 24Z"
                />
                <path
                    fill="#FBBC05"
                    d="M5.27 14.29a7.21 7.21 0 0 1 0-4.58V6.62H1.28a12 12 0 0 0 0 10.76l3.99-3.09Z"
                />
                <path
                    fill="#EA4335"
                    d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.43-3.43C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.28 6.62l3.99 3.09C6.22 6.86 8.87 4.75 12 4.75Z"
                />
            </svg>
            Continuar con Google
        </a>
    </template>

    <p class="text-center text-sm text-muted-foreground">
        ¿No tenés cuenta?
        <TextLink :href="register()" data-test="crear-cuenta"
            >Creá una</TextLink
        >
    </p>

    <p class="text-center text-xs text-muted-foreground">
        La primera vez que entres, un administrador tiene que habilitar tu
        cuenta.
    </p>

    <LinkManual />
</template>
