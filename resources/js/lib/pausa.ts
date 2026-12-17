import type { EnLaCola, FilaDePausa } from '@/types/catalogo';

export const esPausa = (f: EnLaCola | null | undefined): f is FilaDePausa =>
    f != null && 'tipo' in f && f.tipo === 'pausa';

/** Los atajos del editor de pausas, en segundos. */
export const ATAJOS_DE_PAUSA = [5, 10, 15, 30, 60, 120] as const;
export const MAXIMO_DE_UNA_PAUSA = 3600;
/** La nota de una pausa: un renglón corto (igual que en el servidor). */
export const MAXIMO_DE_UNA_NOTA = 120;

/** 5 → «5 s»; 60 → «1 min»; 90 → «1:30». Para los atajos y la píldora. */
export function textoDePausa(segundos: number): string {
    if (segundos < 60) {
        return `${segundos} s`;
    }

    const m = Math.floor(segundos / 60);
    const s = segundos % 60;

    return s === 0 ? `${m} min` : `${m}:${String(s).padStart(2, '0')}`;
}

let urlDelSilencio: string | null = null;

/**
 * Un segundo de silencio en WAV (8 kHz, 16 bits, mono: 16 KB), armado en el
 * navegador. El reproductor lo toca en bucle durante una pausa: así el
 * <audio> sigue sonando y, con la pantalla bloqueada, el celular no congela la
 * página ni le impide arrancar el tema que sigue. No usa la red: anda también
 * sin conexión.
 */
export function silencio(): string {
    if (urlDelSilencio) {
        return urlDelSilencio;
    }

    const muestras = 8000;
    const datos = muestras * 2;
    const b = new DataView(new ArrayBuffer(44 + datos));
    const texto = (en: number, s: string) =>
        s.split('').forEach((c, i) => b.setUint8(en + i, c.charCodeAt(0)));

    texto(0, 'RIFF');
    b.setUint32(4, 36 + datos, true);
    texto(8, 'WAVE');
    texto(12, 'fmt ');
    b.setUint32(16, 16, true); // tamaño del bloque fmt
    b.setUint16(20, 1, true); // PCM
    b.setUint16(22, 1, true); // mono
    b.setUint32(24, muestras, true); // muestras por segundo
    b.setUint32(28, muestras * 2, true); // bytes por segundo
    b.setUint16(32, 2, true); // bytes por muestra
    b.setUint16(34, 16, true); // bits por muestra
    texto(36, 'data');
    b.setUint32(40, datos, true);
    // El resto ya está en cero: silencio.

    urlDelSilencio = URL.createObjectURL(
        new Blob([b.buffer], { type: 'audio/wav' }),
    );

    return urlDelSilencio;
}
