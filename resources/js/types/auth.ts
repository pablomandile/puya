export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    rol: 'coordinador' | 'editor' | 'admin';
    esAdmin: boolean;
    /** Editor o admin: edita las playlists y scripts de otros que ve. */
    esEditor: boolean;
};

export type Auth = {
    user: User;
};
