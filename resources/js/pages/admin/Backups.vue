<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { DatabaseBackup, Download, History, Trash2, Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BackupsController from '@/actions/App/Http/Controllers/Admin/BackupsController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmar } from '@/composables/useConfirmar';

type Backup = {
    archivo: string;
    creado: string;
    original: string | null;
    motivo: 'automatico' | 'manual' | 'antes-de-restaurar' | 'subido';
    tamanio: number;
    resumen: {
        carpetas?: number;
        playlists?: number;
        grupos?: number;
        scripts?: number;
    };
};

type Programa = { activo: boolean; cada_dias: number; guardar: number };

const props = defineProps<{
    backups: Backup[];
    programa: Programa;
    /** El día del próximo automático (AAAA-MM-DD), o null si están apagados. */
    proximo: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Backups', href: BackupsController.index() }],
    },
});

const cuando = (iso: string) =>
    new Date(iso).toLocaleString('es-AR', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });

const dia = (iso: string) =>
    new Date(iso).toLocaleDateString('es-AR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

const motivos: Record<Backup['motivo'], string> = {
    automatico: 'Automático',
    manual: 'Hecho a mano',
    'antes-de-restaurar': 'Antes de restaurar',
    subido: 'Subido',
};

const cuanto = (n: number | undefined, uno: string, varios: string) =>
    n ? (n === 1 ? `1 ${uno}` : `${n} ${varios}`) : '';

const resumen = (b: Backup) =>
    [
        cuanto(b.resumen.carpetas, 'carpeta', 'carpetas'),
        cuanto(b.resumen.playlists, 'playlist', 'playlists'),
        cuanto(b.resumen.grupos, 'grupo', 'grupos'),
        cuanto(b.resumen.scripts, 'script', 'scripts'),
    ]
        .filter(Boolean)
        .join(', ') || 'Vacío';

const tamanio = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toLocaleString('es-AR', { maximumFractionDigits: 1 })} MB`;

// El programa: se edita en la tarjeta y se guarda con el botón.
const programa = ref<Programa>({ ...props.programa });
const erroresDelPrograma = ref<Record<string, string>>({});
watch(
    () => props.programa,
    (p) => (programa.value = { ...p }),
);

const cambioElPrograma = computed(
    () =>
        programa.value.activo !== props.programa.activo ||
        Number(programa.value.cada_dias) !== props.programa.cada_dias ||
        Number(programa.value.guardar) !== props.programa.guardar,
);

const guardarPrograma = () =>
    router.patch(BackupsController.programar.url(), programa.value, {
        preserveScroll: true,
        onSuccess: () => (erroresDelPrograma.value = {}),
        onError: (e) => (erroresDelPrograma.value = e),
    });

const haciendo = ref(false);
const hacerAhora = () =>
    router.post(
        BackupsController.store.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (haciendo.value = true),
            onFinish: () => (haciendo.value = false),
        },
    );

const input = ref<HTMLInputElement | null>(null);
const subiendo = ref(false);
const errorAlSubir = ref('');

const subir = (e: Event) => {
    const archivo = (e.target as HTMLInputElement).files?.[0];

    if (!archivo) {
        return;
    }

    errorAlSubir.value = '';
    router.post(
        BackupsController.subir.url(),
        { archivo },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => (subiendo.value = true),
            onFinish: () => {
                subiendo.value = false;

                if (input.value) {
                    input.value.value = '';
                }
            },
            onError: (errores) => (errorAlSubir.value = errores.archivo ?? ''),
        },
    );
};

const borrar = async (b: Backup) => {
    if (
        !(await confirmar({
            titulo: `¿Borrar el backup del ${cuando(b.creado)}?`,
            mensaje: 'No se puede deshacer.',
            accion: 'Borrar',
            peligro: true,
        }))
    ) {
        return;
    }

    router.delete(BackupsController.destroy.url(b.archivo), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Backups" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Backups</h1>
            <p class="text-sm text-muted-foreground">
                Una copia de todas las playlists, carpetas, grupos y scripts (no
                de la música). Desde acá se puede volver todo, o una parte, a
                como estaba ese día.
            </p>
        </div>

        <section
            class="space-y-4 rounded-lg border p-4"
            data-test="programa-backups"
        >
            <h2 class="font-medium">Automáticos</h2>

            <label class="flex items-center gap-2 text-sm">
                <Checkbox
                    v-model="programa.activo"
                    data-test="backups-activo"
                />
                Hacer un backup automático
            </label>

            <div
                class="flex flex-wrap items-end gap-4"
                :class="{ 'opacity-50': !programa.activo }"
            >
                <div class="grid gap-1.5">
                    <Label for="cada-dias">Cada cuántos días</Label>
                    <Input
                        id="cada-dias"
                        v-model.number="programa.cada_dias"
                        type="number"
                        min="1"
                        max="90"
                        class="w-28"
                        :disabled="!programa.activo"
                    />
                    <InputError :message="erroresDelPrograma.cada_dias" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="guardar">Cuántos se guardan</Label>
                    <Input
                        id="guardar"
                        v-model.number="programa.guardar"
                        type="number"
                        min="1"
                        max="50"
                        class="w-28"
                    />
                    <InputError :message="erroresDelPrograma.guardar" />
                </div>
                <Button
                    :disabled="!cambioElPrograma"
                    data-test="guardar-programa"
                    @click="guardarPrograma"
                >
                    Guardar
                </Button>
            </div>

            <p class="text-sm text-muted-foreground">
                <template v-if="proximo && programa.activo">
                    El próximo: el {{ dia(`${proximo}T12:00:00`) }}, de
                    madrugada.
                </template>
                <template v-else> Apagados: sólo se hacen a mano. </template>
                Se guardan los últimos {{ props.programa.guardar }}, contando
                los hechos a mano; los más viejos se borran solos.
            </p>
        </section>

        <div class="flex flex-wrap items-center gap-2">
            <Button
                :disabled="haciendo"
                data-test="hacer-backup"
                @click="hacerAhora"
            >
                <DatabaseBackup class="size-4" />
                {{ haciendo ? 'Haciendo el backup…' : 'Hacer un backup ahora' }}
            </Button>
            <Button
                variant="outline"
                :disabled="subiendo"
                data-test="subir-backup"
                @click="input?.click()"
            >
                <Upload class="size-4" />
                {{ subiendo ? 'Subiendo…' : 'Subir un backup' }}
            </Button>
            <input
                ref="input"
                type="file"
                accept=".json,application/json"
                class="hidden"
                @change="subir"
            />
        </div>
        <InputError :message="errorAlSubir" />

        <p
            v-if="!backups.length"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Todavía no hay backups.
        </p>

        <ul v-else class="divide-y rounded-md border" data-test="backups">
            <li
                v-for="b in backups"
                :key="b.archivo"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium first-letter:uppercase">
                        {{ cuando(b.creado) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ motivos[b.motivo] ?? b.motivo
                        }}<template v-if="b.original">
                            (es del {{ dia(b.original) }})</template
                        >
                        · {{ resumen(b) }} · {{ tamanio(b.tamanio) }}
                    </p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <Button size="sm" variant="outline" as-child>
                        <Link
                            :href="BackupsController.show(b.archivo)"
                            :data-test="`restaurar-${b.archivo}`"
                        >
                            <History class="size-4" />
                            Restaurar…
                        </Link>
                    </Button>
                    <Button
                        size="icon-sm"
                        variant="ghost"
                        as-child
                        title="Descargar"
                    >
                        <a :href="BackupsController.descargar.url(b.archivo)">
                            <Download class="size-4" />
                            <span class="sr-only">Descargar</span>
                        </a>
                    </Button>
                    <Button
                        size="icon-sm"
                        variant="ghost"
                        title="Borrar"
                        :data-test="`borrar-${b.archivo}`"
                        @click="borrar(b)"
                    >
                        <Trash2 class="size-4" />
                        <span class="sr-only">Borrar</span>
                    </Button>
                </div>
            </li>
        </ul>
    </div>
</template>
