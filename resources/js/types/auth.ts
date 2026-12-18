import type { Lugar } from '@/types/lugares';

export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    /** El rol en el lugar donde está (en un Anexo, siempre coordinador). */
    rol: 'coordinador' | 'editor' | 'admin';
    /** Lo global: el catálogo, la nube, los lugares, las cuentas. Ve todo. */
    esSuperadmin: boolean;
    /** Superadmin, o admin del Centro donde está. */
    esAdmin: boolean;
    /** Editor o admin donde está: edita las playlists y scripts de otros que ve. */
    esEditor: boolean;
    /** Guardar álbumes en el dispositivo para escuchar sin conexión. */
    puedeGuardarSinConexion: boolean;
    /** Dónde dijo que está; null si no eligió (o es superadmin). */
    lugarActual: Lugar | null;
    /** Si puede cambiar de lugar: va a más de uno. */
    variosLugares: boolean;
};

export type Auth = {
    user: User;
};
