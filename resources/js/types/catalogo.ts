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
};
