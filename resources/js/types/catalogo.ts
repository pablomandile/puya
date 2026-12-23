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
    /**
     * En una playlist, el ítem: el mismo tema puede estar dos veces, y es el
     * ítem (no la pista) lo que se desmarca y lo que suena.
     */
    item?: number;
    /**
     * Una parte de un tema dividido suena sólo en un tramo del archivo, en
     * segundos: desde (null o ausente: el principio) hasta (null: el final).
     * `duracion` es entonces lo que dura el tramo.
     */
    desde?: number | null;
    hasta?: number | null;
    /** Parte 1, Parte 2…: el número en el orden del archivo. */
    parte?: number | null;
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

/** Un tema de una playlist, con el checkbox de quien la está mirando. */
export type TemaDePlaylist = FilaCancion & {
    tipo: 'tema';
    item: number;
    /** El bloque (de un grupo insertado) donde está; null, suelto. */
    bloque: number | null;
    marcada: boolean;
    /** Su álbum está habilitado para quien mira. Si no, aparece en gris y no suena. */
    escuchable: boolean;
    /** Lo que dura el tema entero (el tope para cortar o ajustar una parte). */
    duracionTema: number | null;
    /** Hay otra parte que arranca donde termina esta: se pueden unir. */
    continua: boolean;
};

/**
 * Una pausa de una playlist: un silencio de `duracion` segundos, sin archivo.
 * También entra en la cola del reproductor, que la «toca» como un silencio.
 */
export type FilaDePausa = {
    tipo: 'pausa';
    item: number;
    /** En la cola del reproductor no viene: sólo en la playlist. */
    bloque?: number | null;
    marcada: boolean;
    duracion: number;
    /** Para qué es: «Tiempo para acomodar el micrófono». */
    nota: string | null;
};

/** Lo que hay en una playlist: temas y pausas. */
export type FilaDePlaylist = TemaDePlaylist | FilaDePausa;

/** Lo que entra en la cola del reproductor. */
export type EnLaCola = FilaCancion | FilaDePausa;

/** Una playlist en la barra lateral y en el menú «Agregar a playlist». */
export type ResumenPlaylist = {
    id: number;
    nombre: string;
    mia: boolean;
    editable: boolean;
    autor: string;
    /** No está en ningún lugar: la ven sólo su dueño y los admins. */
    privada: boolean;
    /** La carpeta donde va en la barra lateral, si está en una que se ve. */
    carpeta: number | null;
    /** Es un grupo: se inserta (copiado) en otras playlists. */
    grupo: boolean;
};

/**
 * Un bloque de una playlist: lo que quedó al insertar un grupo. Sus ítems van
 * seguidos y se mueven juntos; `padre` es el bloque donde está, si está
 * adentro de otro.
 */
export type BloqueDePlaylist = {
    id: number;
    padre: number | null;
    nombre: string;
};

/** Una carpeta de playlists («Retiro de enero»), en la barra lateral. */
export type ResumenCarpeta = {
    id: number;
    nombre: string;
    mia: boolean;
    editable: boolean;
    autor: string;
    /** No está en ningún lugar: la ven sólo su dueño y los admins. */
    privada: boolean;
};

export type PlaylistDetalle = {
    id: number;
    nombre: string;
    descripcion: string | null;
    /** Es un grupo: se inserta (copiado) en otras playlists. */
    esGrupo: boolean;
    autor: string;
    mia: boolean;
    editable: boolean;
    /** La carpeta donde está («Retiro de enero ›»), si está en una. */
    carpeta: { id: number; nombre: string } | null;
    /** Con las pausas. */
    duracionTotal: number;
    pausas: number;
    portadas: string[];
};

/** Un script en la barra lateral. */
export type ResumenScript = {
    id: number;
    nombre: string;
    /** No está en ningún lugar: lo ven sólo su dueño y los admins. */
    privado: boolean;
    /** Quien mira lo puede cambiar (y soltarle playlists encima). */
    editable: boolean;
};

export type ScriptDetalle = {
    id: number;
    nombre: string;
    notasInicio: string | null;
    notasFin: string | null;
    autor: string;
    actualizado: string | null;
    /** Lo puede cambiar quien mira: su dueño, un admin o un editor. */
    editable: boolean;
    mio: boolean;
    duracionTotal: number;
    temas: number;
};

export type LineaDeScript = {
    id: number;
    /** Null en las pausas: no llevan número. */
    numero: number | null;
    esPausa: boolean;
    titulo: string;
    interprete: string | null;
    album: string | null;
    duracion: number | null;
    /** Si es una parte de un tema: «12:30–20:40». */
    tramo: string | null;
    comentario: string | null;
    /** Para escucharla, si el tema sigue en el catálogo. */
    fila: FilaCancion | null;
};

export type BloqueDeScript = {
    id: number;
    titulo: string;
    playlistId: number | null;
    duracion: number;
    /** Sin las pausas. */
    temas: number;
    lineas: LineaDeScript[];
};
