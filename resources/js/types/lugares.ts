export type TipoDeLugar = 'centro' | 'anexo';

export type Lugar = {
    id: number;
    nombre: string;
    tipo: TipoDeLugar;
    /** La URL del logo, o null si no tiene. */
    logo: string | null;
};

/** Lo que manda el servidor sobre los lugares de un álbum, una playlist o un script. */
export type LugaresDeItem = {
    /** Dónde se ve. Vacío: sólo su dueño y los admins. */
    seVeEn: string[];
    puedeHabilitar: boolean;
    /** Para el admin: todos los lugares y los que tiene tildados. */
    todos: Lugar[];
    elegidos: number[];
    /** Álbumes de sus temas que faltan en alguno de sus lugares. */
    faltantes: number;
};

export const NOMBRE_DEL_TIPO: Record<TipoDeLugar, string> = {
    centro: 'Centro',
    anexo: 'Anexo',
};
