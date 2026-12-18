<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import LugaresDeUsuario from '@/components/lugares/LugaresDeUsuario.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/composables/useInitials';
import type { Lugar } from '@/types/lugares';

type Estado = 'pendiente' | 'aprobado' | 'bloqueado';

type Rol = 'coordinador' | 'editor' | 'admin';

/**
 * Coordinador: escucha lo de sus lugares y arma sus playlists y scripts.
 * Editor: además edita las playlists y scripts de otros que ve. Admin: todo.
 */
const roles: { valor: Rol; nombre: string }[] = [
    { valor: 'coordinador', nombre: 'Coordinador' },
    { valor: 'editor', nombre: 'Editor' },
    { valor: 'admin', nombre: 'Admin' },
];

type Usuario = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    rol: Rol;
    estado: Estado;
    confirmado: boolean;
    conGoogle: boolean;
    lugares: number[];
    desde: string | null;
    esYo: boolean;
};

defineProps<{
    usuarios: Usuario[];
    filtro: Estado | null;
    pendientes: number;
    lugares: Lugar[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usuarios', href: UsuariosController.index() }],
    },
});

const { getInitials } = useInitials();

const filtros: { valor: Estado | null; texto: string }[] = [
    { valor: null, texto: 'Todos' },
    { valor: 'pendiente', texto: 'Pendientes' },
    { valor: 'aprobado', texto: 'Aprobados' },
    { valor: 'bloqueado', texto: 'Bloqueados' },
];

const etiquetaDeEstado: Record<Estado, string> = {
    pendiente: 'Pendiente',
    aprobado: 'Aprobado',
    bloqueado: 'Bloqueado',
};

// Con los lugares que el admin está viendo: si la persona los cambió
// mientras tanto, el servidor no la aprueba a ciegas.
const cambiarEstado = (u: Usuario, estado: 'aprobado' | 'bloqueado') =>
    router.patch(
        UsuariosController.estado.url(u.id),
        { estado, lugares_vistos: u.lugares },
        { preserveScroll: true },
    );

const cambiarRol = (u: Usuario, rol: Rol) =>
    router.patch(
        UsuariosController.rol.url(u.id),
        { rol },
        { preserveScroll: true },
    );

const fecha = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleDateString('es-AR', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          })
        : '';
</script>

<template>
    <Head title="Usuarios" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Usuarios</h1>
            <p class="text-sm text-muted-foreground">
                Quién puede escuchar, con qué rol y en qué lugares.
                <template v-if="pendientes">
                    Hay {{ pendientes }}
                    {{ pendientes === 1 ? 'cuenta' : 'cuentas' }} esperando
                    aprobación.
                </template>
            </p>
        </div>

        <nav class="flex flex-wrap gap-1" aria-label="Filtrar por estado">
            <Button
                v-for="f in filtros"
                :key="f.texto"
                size="sm"
                :variant="filtro === f.valor ? 'secondary' : 'ghost'"
                as-child
            >
                <Link
                    :href="
                        UsuariosController.index({
                            query: f.valor ? { estado: f.valor } : {},
                        })
                    "
                    preserve-state
                >
                    {{ f.texto }}
                </Link>
            </Button>
        </nav>

        <p
            v-if="!usuarios.length"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            No hay usuarios en este estado.
        </p>

        <ul v-else class="divide-y rounded-md border">
            <li
                v-for="u in usuarios"
                :key="u.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-3 p-4"
                :data-test="`usuario-${u.id}`"
            >
                <div class="flex min-w-0 flex-1 basis-60 items-center gap-3">
                    <Avatar class="size-9 shrink-0">
                        <AvatarImage v-if="u.avatar" :src="u.avatar" alt="" />
                        <AvatarFallback>{{
                            getInitials(u.name)
                        }}</AvatarFallback>
                    </Avatar>
                    <div class="min-w-0">
                        <p class="truncate font-medium">
                            {{ u.name }}
                            <span
                                v-if="u.esYo"
                                class="font-normal text-muted-foreground"
                                >(vos)</span
                            >
                        </p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ u.email }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Se registró el {{ fecha(u.desde) }}
                            {{ u.conGoogle ? '· con Google' : '· con email' }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Badge
                        :variant="
                            u.estado === 'aprobado'
                                ? 'secondary'
                                : u.estado === 'pendiente'
                                  ? 'default'
                                  : 'destructive'
                        "
                    >
                        {{ etiquetaDeEstado[u.estado] }}
                    </Badge>
                    <Badge v-if="u.rol !== 'coordinador'" variant="outline">
                        {{ u.rol === 'admin' ? 'Admin' : 'Editor' }}
                    </Badge>
                    <Badge
                        v-if="!u.confirmado"
                        variant="outline"
                        class="border-dashed"
                        title="Todavía no abrió el enlace que le mandamos por email. Hasta entonces no se puede aprobar."
                        :data-test="`sin-confirmar-${u.id}`"
                    >
                        Email sin confirmar
                    </Badge>
                </div>

                <div class="flex flex-wrap gap-2">
                    <LugaresDeUsuario
                        v-if="u.estado !== 'bloqueado' && u.rol !== 'admin'"
                        :usuario="u"
                        :lugares="lugares"
                    />
                    <Button
                        v-if="u.estado !== 'aprobado'"
                        size="sm"
                        :disabled="!u.confirmado"
                        @click="cambiarEstado(u, 'aprobado')"
                    >
                        {{
                            u.estado === 'bloqueado' ? 'Desbloquear' : 'Aprobar'
                        }}
                    </Button>
                    <Button
                        v-if="u.estado !== 'bloqueado' && !u.esYo"
                        size="sm"
                        variant="ghost"
                        @click="cambiarEstado(u, 'bloqueado')"
                    >
                        {{ u.estado === 'pendiente' ? 'Rechazar' : 'Bloquear' }}
                    </Button>
                    <!-- El rol: un selector, ahora que son tres. -->
                    <select
                        v-if="u.estado === 'aprobado'"
                        :value="u.rol"
                        :aria-label="`Rol de ${u.name}`"
                        title="Coordinador: escucha lo de sus lugares y arma lo suyo. Editor: además edita lo de otros que ve. Admin: todo."
                        class="h-8 rounded-md border border-input bg-background px-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        :data-test="`rol-${u.id}`"
                        @change="
                            cambiarRol(
                                u,
                                ($event.target as HTMLSelectElement)
                                    .value as Rol,
                            )
                        "
                    >
                        <option
                            v-for="r in roles"
                            :key="r.valor"
                            :value="r.valor"
                        >
                            {{ r.nombre }}
                        </option>
                    </select>
                </div>
            </li>
        </ul>
    </div>
</template>
