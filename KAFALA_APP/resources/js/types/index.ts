export interface SharedRole {
    code: string;
    name: string;
}

export interface SharedAuthUser {
    id: number;
    name: string;
    email: string;
    username: string | null;
    role: SharedRole | null;
    permissions: string[];
}

export interface SharedFlash {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
    info?: string | null;
}

export interface SharedPageProps {
    auth: {
        user: SharedAuthUser | null;
    };
    flash: SharedFlash;
    [key: string]: unknown;
}
