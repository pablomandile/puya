/** 205 → "3:25"; 3725 → "1:02:05". */
export function duracion(segundos: number | null | undefined): string {
    if (segundos === null || segundos === undefined || !isFinite(segundos)) {
        return '–:––';
    }

    const total = Math.max(0, Math.floor(segundos));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = String(total % 60).padStart(2, '0');

    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

/**
 * Lo que alguien escribe como tiempo, en segundos: "12:30" → 750,
 * "1:02:30" → 3750, "45" → 45. Null si no se entiende.
 */
export function leerTiempo(texto: string): number | null {
    const partes = texto.trim().replace(/[.,]/g, ':').split(':');

    if (partes.length > 3 || partes.some((p) => !/^\d+$/.test(p))) {
        return null;
    }

    const numeros = partes.map(Number);

    // Los minutos y segundos que no van primeros no pasan de 59.
    if (numeros.slice(1).some((n) => n > 59)) {
        return null;
    }

    return numeros.reduce((total, n) => total * 60 + n, 0);
}

/** 3725 → "1 h 2 min"; 2700 → "45 min". Para totales de un álbum o una lista. */
export function duracionLarga(segundos: number): string {
    const minutos = Math.round(segundos / 60);
    const h = Math.floor(minutos / 60);
    const m = minutos % 60;

    if (h === 0) {
        return `${m} min`;
    }

    return m === 0 ? `${h} h` : `${h} h ${m} min`;
}

/** 5242880 → "5 MB". */
export function tamanio(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    const mb = bytes / (1024 * 1024);

    // El espacio libre de un teléfono se lee en GB: «10.240 MB» no se entiende.
    if (mb >= 1024) {
        const gb = mb / 1024;

        return `${gb.toLocaleString('es-AR', { maximumFractionDigits: gb < 10 ? 1 : 0 })} GB`;
    }

    return `${mb.toLocaleString('es-AR', { maximumFractionDigits: mb < 10 ? 1 : 0 })} MB`;
}

/**
 * Un UUID v4. `crypto.randomUUID()` sólo existe en contextos seguros (https o
 * localhost), y en desarrollo la app corre en http://puya.test.
 */
export function uuid(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');

    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
