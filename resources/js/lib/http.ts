/**
 * Pedidos JSON fuera de Inertia (la subida, la nube, el audio), con el token
 * CSRF que Laravel deja en la cookie XSRF-TOKEN.
 */
export function tokenXsrf(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
}

export type Respuesta<T = Record<string, any>> = {
    status: number;
    datos: T;
};

/**
 * Devuelve el status y el cuerpo, sin tirar excepción por un 4xx o 5xx: quien
 * llama decide qué hacer con cada uno. Sólo tira si se cortó la conexión.
 */
export async function pedirJson<T = Record<string, any>>(
    url: string,
    opciones: { method?: string; body?: unknown } = {},
): Promise<Respuesta<T>> {
    const res = await fetch(url, {
        method: opciones.method ?? 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': tokenXsrf(),
        },
        body:
            opciones.body === undefined
                ? undefined
                : JSON.stringify(opciones.body),
        credentials: 'same-origin',
    });

    let datos = {} as T;

    try {
        datos = (await res.json()) as T;
    } catch {
        // Un 413 o un 504 del proxy no vienen en JSON.
    }

    return { status: res.status, datos };
}

/** El primer mensaje de error de una respuesta de validación de Laravel. */
export function primerError(datos: Record<string, any>): string | null {
    const errores = datos?.errors as Record<string, string[]> | undefined;

    if (errores) {
        return Object.values(errores)[0]?.[0] ?? null;
    }

    return typeof datos?.message === 'string' ? datos.message : null;
}

export const esperar = (ms: number) =>
    new Promise((listo) => setTimeout(listo, ms));
