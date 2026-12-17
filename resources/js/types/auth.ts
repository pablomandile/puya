export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    esAdmin: boolean;
    /** Editor o admin: arma scripts y edita cualquier playlist. */
    esEditor: boolean;
};

export type Auth = {
    user: User;
};
