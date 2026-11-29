export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    esAdmin: boolean;
};

export type Auth = {
    user: User;
};
