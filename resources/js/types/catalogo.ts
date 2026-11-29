export type AlbumDetalle = {
    id: number;
    titulo: string;
    interprete: string | null;
    anio: number | null;
    genero: string | null;
    portada: string | null;
    portadaManual: boolean;
    revisar: boolean;
    duracionTotal: number;
    /** El nombre de la nube de donde vino, o null si se subió a mano. */
    nube: string | null;
    /** Pistas importadas de la nube a las que todavía no se les leyeron los tags. */
    sinLeer: number;
};

export type PistaDetalle = {
    id: number;
    titulo: string;
    interprete: string | null;
    compositor: string | null;
    numero: number | null;
    disco: number | null;
    anio: number | null;
    genero: string | null;
    duracion: number | null;
    bitrate: number | null;
    tamanio: number;
    nombreOriginal: string;
    /** Todos los tags del MP3 por formato (id3v2, id3v1) y los datos técnicos (audio). */
    tags: Record<string, Record<string, string>>;
    /** Un admin corrigió sus tags en la web. */
    editada: boolean;
    /** El audio está en el disco del servidor y se puede escuchar ya. */
    enServer: boolean;
    /** Hay copia en la nube (se puede traer, o liberar del servidor). */
    enNube: boolean;
    /** Ya se leyeron sus tags (una importada de la nube nace sin leer). */
    leida: boolean;
};

/** Un álbum en una grilla de carátulas. */
export type TarjetaAlbum = {
    id: number;
    titulo: string;
    interprete: string | null;
    anio: number | null;
    portada: string | null;
    revisar: boolean;
};

/**
 * Una canción en una lista (Canciones, el buscador, las playlists). Es también
 * lo que recibe la cola del reproductor.
 */
export type FilaCancion = {
    id: number;
    titulo: string;
    /** El de la pista o, si no tiene, el del álbum. */
    interprete: string | null;
    numero: number | null;
    disco: number | null;
    anio: number | null;
    genero: string | null;
    duracion: number | null;
    /** Está sólo en la nube: se trae al darle play. */
    enLaNube: boolean;
    album: {
        id: number;
        titulo: string;
        interprete: string | null;
        portada: string | null;
    };
};

export type ResumenInterprete = {
    nombre: string;
    albumes: number;
    canciones: number;
};

export type OrdenCanciones =
    | 'titulo'
    | 'interprete'
    | 'album'
    | 'anio'
    | 'genero'
    | 'duracion';
