import { shallowRef } from 'vue';

/**
 * Una confirmación con un modal en vez del `confirm()` del navegador. Hay un
 * solo modal para toda la app (Confirmar.vue, en el layout); cada página lo
 * pide con `await confirmar({...})`, que da true si se confirmó.
 */
export type OpcionesDeConfirmar = {
    titulo: string;
    mensaje?: string;
    /** El texto del botón que confirma. */
    accion?: string;
    /** Borrar, quitar, sacar: el botón va en rojo. */
    peligro?: boolean;
};

type Pedido = OpcionesDeConfirmar & { responder: (ok: boolean) => void };

// shallowRef: guarda el objeto tal cual (sin proxy), para poder compararlo.
const pedido = shallowRef<Pedido | null>(null);

export function confirmar(opciones: OpcionesDeConfirmar): Promise<boolean> {
    // Si había otro abierto, ése queda cancelado.
    pedido.value?.responder(false);

    return new Promise((resolver) => {
        const nuevo: Pedido = {
            ...opciones,
            responder: (ok) => {
                if (pedido.value === nuevo) {
                    pedido.value = null;
                }

                resolver(ok);
            },
        };

        pedido.value = nuevo;
    });
}

export function useConfirmar() {
    return { pedido };
}
