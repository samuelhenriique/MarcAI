export type Usuario = {
    id: number;
    nome: string;
    email: string;
    avatar?: string;
    negocio_id: number;
    papel: 'dono' | 'profissional';
    email_verificado_em: string | null;
    two_factor_enabled?: boolean;
    criado_em: string;
    atualizado_em: string;
    [key: string]: unknown;
};

export type Negocio = {
    id: number;
    nome: string;
    slug: string;
};

export type Auth = {
    user: Usuario;
    negocio: Negocio | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
