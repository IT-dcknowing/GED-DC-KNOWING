import { api } from '@/api/client';
import type { AdminUser } from '@/api/admin';
import type { CurrentUser, OrganizationType } from '@/api/auth';
import type { ClientMeta } from '@/api/clients';

/*
| Compagnies (étape A), routes /api/v1/companies, réservées au Super Administrateur de la plateforme.
*/

export type CompanyAdministrator = { id: number; name: string; email: string; is_active: boolean };

/** Types d'organisation (02/12/2026) : choisi à la création, définitif. */
export const ORGANIZATION_TYPES: { value: OrganizationType; label: string; description: string }[] = [
    {
        value: 'cabinet',
        label: 'Cabinet',
        description: 'Cabinet comptable ou d\'expertise : clients, dossiers permanents, exercices annuels et archives.',
    },
    {
        value: 'entreprise',
        label: 'Entreprise',
        description: 'Entreprise : documents internes classés par service (finances, RH, juridique, achats, contrats).',
    },
];

export type Company = {
    id: number;
    code: string;
    name: string;
    type?: OrganizationType;
    type_label?: string;
    rccm: string | null;
    dfe: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
    logo_url?: string | null;
    users_count?: number;
    /** Quota de stockage en Go (étape 2, B4) ; null : illimité. */
    storage_quota_gb?: number | null;
    /** Espace utilisé : taille réelle des fichiers, toutes versions comprises. */
    storage_used_bytes?: number;
    administrators?: CompanyAdministrator[];
    created_at: string | null;
    created_by?: { id: number; name: string } | null;
};

export type CompanyListResponse = { data: Company[]; meta: ClientMeta };

export type CompanyFilters = { search?: string; status?: '' | 'active' | 'inactive'; page?: number };

export type CompanyPayload = {
    code?: string;
    /** Obligatoire à la création, refusé ensuite. */
    type?: OrganizationType;
    name: string;
    rccm: string | null;
    dfe: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    storage_quota_gb?: number | null;
};

/** Règle d'affichage : le serveur applique la même permission (companies.manage). */
export function canManageCompanies(user: CurrentUser | null | undefined): boolean {
    return user?.permissions.includes('companies.manage') ?? false;
}

/** Compte de la plateforme : sans compagnie (Super Administrateur). */
export function isPlatformAccount(user: CurrentUser | null | undefined): boolean {
    return user !== null && user !== undefined && (user.company ?? null) === null;
}

export async function listCompanies(filters: CompanyFilters): Promise<CompanyListResponse> {
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value !== undefined));
    const { data } = await api.get<CompanyListResponse>('/companies', { params });

    return data;
}

export async function createCompany(payload: CompanyPayload): Promise<Company> {
    const { data } = await api.post<{ data: Company }>('/companies', payload);

    return data.data;
}

export async function updateCompany(id: number, payload: Omit<CompanyPayload, 'code'>): Promise<Company> {
    const { data } = await api.patch<{ data: Company }>(`/companies/${id}`, payload);

    return data.data;
}

export async function setCompanyActive(id: number, active: boolean): Promise<Company> {
    const { data } = await api.post<{ data: Company }>(`/companies/${id}/${active ? 'activate' : 'deactivate'}`);

    return data.data;
}

/** Le mot de passe temporaire n'est renvoyé qu'une seule fois, ici. */
export async function createCompanyAdministrator(
    companyId: number,
    payload: { name: string; email: string },
): Promise<{ user: AdminUser; temporaryPassword: string }> {
    const { data } = await api.post<{ data: AdminUser; temporary_password: string }>(`/companies/${companyId}/administrators`, payload);

    return { user: data.data, temporaryPassword: data.temporary_password };
}

/* Logo (étape C) : PNG, JPG ou WebP, 2 Mo au plus. */

function logoForm(file: File): FormData {
    const form = new FormData();
    form.append('logo', file);

    return form;
}

/** Logo de la compagnie du compte connecté (Administrateur de compagnie). */
export async function uploadOwnLogo(file: File): Promise<string | null> {
    const { data } = await api.post<{ data: { own_logo_url: string | null } }>('/company/logo', logoForm(file));

    return data.data.own_logo_url;
}

export async function removeOwnLogo(): Promise<void> {
    await api.delete('/company/logo');
}

/** Logo d'une compagnie, par le Super Administrateur. */
export async function uploadCompanyLogo(companyId: number, file: File): Promise<string | null> {
    const { data } = await api.post<{ data: { logo_url: string | null } }>(`/companies/${companyId}/logo`, logoForm(file));

    return data.data.logo_url;
}

export async function removeCompanyLogo(companyId: number): Promise<void> {
    await api.delete(`/companies/${companyId}/logo`);
}