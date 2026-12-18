import { ref } from 'vue';

/**
 * El bloqueo de pantalla: un velo que no deja tocar nada (para que un roce no
 * pause ni salte de tema en medio de una ceremonia) y que se saca deslizando.
 *
 * El estado vive a nivel de módulo, como las demás piezas compartidas del
 * layout: lo prende el candado de la barra o del reproductor del celular, y lo
 * dibuja BloqueoDePantalla.vue. No se guarda entre recargas: recargar es un
 * gesto deliberado.
 */
const bloqueada = ref(false);

const bloquear = () => {
    bloqueada.value = true;
};

const desbloquear = () => {
    bloqueada.value = false;
};

export function useBloqueo() {
    return { bloqueada, bloquear, desbloquear };
}
