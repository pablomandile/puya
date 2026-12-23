<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import ActividadController from '@/actions/App/Http/Controllers/Admin/ActividadController';
import UsuariosController from '@/actions/App/Http/Controllers/Admin/UsuariosController';
import LogoDeLugar from '@/components/lugares/LogoDeLugar.vue';
import LugaresDeUsuario from '@/components/lugares/LugaresDeUsuario.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/composables/useInitials';
import type { Lugar } from '@/types/lugares';
import { confirmar } from '@/composables/useConfirmar';

type Estado = 'pendiente' | 'aprobado' | 'bloqueado';

type Rol = 'coordinador' | 'editor' | 'admin';

/**
 * El rol es de cada lugar. Coordinador: escucha lo del lugar y arma sus
 * playlists y scripts. Editor: además edita las de otros que se ven ahí.
 * Admin: además elige qué se ve en su Centro y quién va. En un Anexo todos
 * son coordinadores. El superadmin, aparte, maneja todo.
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
    superadmin: boolean;
    estado: Estado;
    confirmado: boolean;
    conGoogle: boolean;
    lugares: { id: number; rol: Rol }[];
    desde: string | null;
    esYo: boolean;
};

const props = defineProps<{
    usuarios: Usuario[];
    filtro: Estado | null;
    pendientes: number;
    /** Los que puede manejar quien mira: todos, o su Centro. */
    lugares: Lugar[];
    esSuperadmin: boolean;
}>();

/** Sus lugares, con el nombre y el tipo, en el orden de la lista de lugares. */
const lugaresDe = (u: Usuario) =>
    props.lugares
        .map((l) => ({
            lugar: l,
            rol: u.lugares.find((m) => m.id === l.id)?.rol,
        }))
        .filter((x): x is { lugar: Lugar; rol: Rol } => x.rol !== undefined);

const ids = (u: Usuario) => u.lugares.map((m) => m.id);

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
        { estado, lugares_vistos: ids(u) },
        { preserveScroll: true },
    );

const cambiarRol = (u: Usuario, lugar: number, rol: Rol) =>
    router.patch(
        UsuariosController.rol.url(u.id),
        { lugar, rol },
        { preserveScroll: true },
    );

const cambiarSuperadmin = async (u: Usuario, superadmin: boolean) => {
    if (
        superadmin &&
        !(await confirmar({
            titulo: `¿Hacer superadministrador a ${u.name}?`,
            mensaje:
                'Va a ver y manejar todo: el catálogo, la nube, todos los lugares y todas las cuentas.',
            accion: 'Hacer superadmin',
        }))
    ) {
        return;
    }

    router.patch(
        UsuariosController.superadmin.url(u.id),
        { superadmin },
        { preserveScroll: true },
    );
};

/** El admin de un Centro le revoca el acceso a su Centro (los demás lugares quedan). */
const sacarDelCentro = async (u: Usuario) => {
    const centro = props.lugares[0];

    if (
        !centro ||
        !(await confirmar({
            titulo: `¿Sacar a ${u.name} de ${centro.nombre}?`,
            mensaje:
                'Deja de ver lo de este Centro. Sus otros lugares no cambian.',
            accion: 'Sacar',
            peligro: true,
        }))
    ) {
        return;
    }

    router.put(
        UsuariosController.lugares.url(u.id),
        { lugares: [] },
        { preserveScroll: true },
    );
};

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
                <template v-if="esSuperadmin">
                    Quién puede escuchar, en qué lugares y con qué rol en cada
                    uno.
                </template>
                <template v-else>
                    Quién va a {{ lugares[0]?.nombre }} y con qué rol.
                </template>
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
                    <Badge
                        v-if="u.superadmin"
                        variant="outline"
                        :data-test="`superadmin-${u.id}`"
                    >
                        Superadmin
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
                        v-if="u.estado !== 'bloqueado'"
                        :usuario="{ id: u.id, name: u.name, lugares: ids(u) }"
                        :lugares="lugares"
                    />
                    <Button
                        v-if="
                            u.estado === 'pendiente' ||
                            (u.estado === 'bloqueado' && esSuperadmin)
                        "
                        size="sm"
                        :disabled="!u.confirmado"
                        @click="cambiarEstado(u, 'aprobado')"
                    >
                        {{
                            u.estado === 'bloqueado' ? 'Desbloquear' : 'Aprobar'
                        }}
                    </Button>
                    <!-- Bloquear una cuenta entera: sólo el superadmin (puede estar en otros lugares). -->
                    <Button
                        v-if="
                            esSuperadmin && u.estado !== 'bloqueado' && !u.esYo
                        "
                        size="sm"
                        variant="ghost"
                        @click="cambiarEstado(u, 'bloqueado')"
                    >
                        {{ u.estado === 'pendiente' ? 'Rechazar' : 'Bloquear' }}
                    </Button>
                    <Button
                        v-if="!esSuperadmin && !u.esYo && u.lugares.length"
                        size="sm"
                        variant="ghost"
                        :data-test="`sacar-${u.id}`"
                        @click="sacarDelCentro(u)"
                    >
                        Sacar del Centro
                    </Button>
                    <Button
                        v-if="esSuperadmin && u.estado === 'aprobado'"
                        size="sm"
                        variant="ghost"
                        :data-test="`superadmin-boton-${u.id}`"
                        @click="cambiarSuperadmin(u, !u.superadmin)"
                    >
                        {{
                            u.superadmin
                                ? 'Quitar superadmin'
                                : 'Hacer superadmin'
                        }}
                    </Button>
                    <Button
                        v-if="esSuperadmin && u.estado !== 'pendiente'"
                        size="sm"
                        variant="ghost"
                        as-child
                    >
                        <Link
                            :href="
                                ActividadController.index({
                                    query: { usuario: u.id },
                                })
                            "
                            :data-test="`actividad-de-${u.id}`"
                        >
                            Actividad
                        </Link>
                    </Button>
                </div>

                <!-- El rol en cada lugar: en un Centro se elige; en un Anexo, siempre coordinador. -->
                <ul
                    v-if="lugaresDe(u).length"
                    class="flex w-full flex-wrap gap-2 text-sm"
                    :aria-label="`Roles de ${u.name}`"
                >
                    <li
                        v-for="m in lugaresDe(u)"
                        :key="m.lugar.id"
                        class="flex items-center gap-2 rounded-md border px-2 py-1"
                    >
                        <!-- Una caja fija: el logo se mide contra lo que lo contiene, y un chip no tiene ancho propio. -->
                        <span class="flex w-8 shrink-0 justify-center">
                            <LogoDeLugar :lugar="m.lugar" />
                        </span>
                        <span class="truncate">{{ m.lugar.nombre }}</span>
                        <select
                            v-if="
                                m.lugar.tipo === 'centro' &&
                                u.estado === 'aprobado'
                            "
                            :value="m.rol"
                            :aria-label="`Rol de ${u.name} en ${m.lugar.nombre}`"
                            title="Coordinador: escucha y arma lo suyo. Editor: además edita lo de otros que se ve ahí. Admin: además elige qué se ve en el Centro y quién va."
                            class="h-7 rounded-md border border-input bg-background px-1.5 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            :data-test="`rol-${u.id}-${m.lugar.id}`"
                            @change="
                                cambiarRol(
                                    u,
                                    m.lugar.id,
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
                        <span v-else class="text-muted-foreground">
                            · {{ roles.find((r) => r.valor === m.rol)?.nombre }}
                        </span>
                    </li>
                </ul>
            </li>
        </ul>
    </div>
</template>
