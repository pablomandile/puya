import type { FilaDelArchivo } from '@/components/respaldo/ElegirDelArchivo.vue';

/** «un tema y una pausa», «4 temas», «2 pausas»; vacío si no tiene nada. */
export const temasYPausas = (temas: number, pausas: number): string =>
    [
        temas ? (temas === 1 ? 'un tema' : `${temas} temas`) : '',
        pausas ? (pausas === 1 ? 'una pausa' : `${pausas} pausas`) : '',
    ]
        .filter(Boolean)
        .join(' y ');

/** Lo que hace falta de un archivo de Puya (ver app/Backups/ArmarArchivo.php) para mostrarlo. */
export type ArchivoDePuya = {
    formato: 'puya';
    version: number;
    tipo: 'exportacion' | 'backup';
    creado: string;
    carpetas: { id: number; nombre: string }[];
    playlists: {
        id: number;
        nombre: string;
        es_grupo: boolean;
        carpeta_id: number | null;
        items: { pista_id: number | null }[];
    }[];
    scripts: { id: number; nombre: string; bloques: unknown[] }[];
};

/** El JSON de un archivo de Puya, o null si no lo es. Lo valida de verdad el servidor. */
export function leerArchivo(texto: string): ArchivoDePuya | null {
    try {
        const datos = JSON.parse(texto) as Partial<ArchivoDePuya> | null;

        if (
            !datos ||
            datos.formato !== 'puya' ||
            !Array.isArray(datos.carpetas) ||
            !Array.isArray(datos.playlists) ||
            !Array.isArray(datos.scripts)
        ) {
            return null;
        }

        return datos as ArchivoDePuya;
    } catch {
        return null;
    }
}

/** Las filas para ElegirDelArchivo. */
export function filasDelArchivo(archivo: ArchivoDePuya): {
    carpetas: FilaDelArchivo[];
    playlists: FilaDelArchivo[];
    scripts: FilaDelArchivo[];
} {
    const carpetas = new Set(archivo.carpetas.map((c) => c.id));

    return {
        carpetas: archivo.carpetas.map((c) => ({ id: c.id, nombre: c.nombre })),
        playlists: archivo.playlists.map((p) => {
            const pausas = p.items.filter((i) => i.pista_id === null).length;

            return {
                id: p.id,
                nombre: p.nombre,
                grupo: p.es_grupo,
                carpeta:
                    p.carpeta_id !== null && carpetas.has(p.carpeta_id)
                        ? p.carpeta_id
                        : null,
                detalle:
                    temasYPausas(p.items.length - pausas, pausas) || 'Vacía',
            };
        }),
        scripts: archivo.scripts.map((s) => ({
            id: s.id,
            nombre: s.nombre,
            detalle:
                s.bloques.length === 1
                    ? 'Una playlist'
                    : `${s.bloques.length} playlists`,
        })),
    };
}
