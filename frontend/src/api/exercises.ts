import { api } from '@/api/client';
import type { CurrentUser } from '@/api/auth';
import type { ClientMeta } from '@/api/clients';

/*
| Module Exercices annuels (lot 2.3), routes /api/v1/exercises.
| Le serveur décide de la visibilité (clients visibles) et des actions permises (champ « can »).
*/

export type ExerciseStatus = 'actif' | 'cloture' | 'archive';

export type ExercisePerson = { id: number; name: string };

export type Exercise = {
    id: number;
    client_id: number;
    client?: { id: number; code: string; name: string };
    annee: number;
    statut: ExerciseStatus;
    statut_label: string;
    opened_on: string | null;
    date_cloture: string | null;
    cloture_par?: ExercisePerson | null;
    reopened_at: string | null;
    reopened_by?: ExercisePerson | null;
    reopen_reason: string | null;
    folder?: { id: number; path: string; is_read_only: boolean } | null;
    created_by?: ExercisePerson | null;
    created_at: string | null;
    /** Disponible avec le module Documents (lot 3) : null tant qu'il n'existe pas. */
    documents_count: number | null;
    /** Disponible avec l'archivage (lot 5.1) : null tant qu'il n'existe pas. */
    archive: null;
    can: { close: boolean; reopen: boolean } | null;
};

export type CreatableClient = { id: number; code: string; name: string };

export type ExerciseListResponse = {
    data: Exercise[];
    meta: ClientMeta;
    years: number[];
    creatable_clients: CreatableClient[];
};

export type ExerciseFilters = { search?: string; statut?: '' | ExerciseStatus; annee?: string; page?: number };

/** Règle d'affichage : le serveur applique la même permission et le périmètre du compte. */
export function canCreateExercises(user: CurrentUser | null | undefined): boolean {
    return user?.permissions.includes('exercises.create') ?? false;
}

export async function listExercises(filters: ExerciseFilters): Promise<ExerciseListResponse> {
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value !== undefined));
    const { data } = await api.get<ExerciseListResponse>('/exercises', { params });

    return data;
}

export async function listClientExercises(clientId: number): Promise<Exercise[]> {
    const { data } = await api.get<{ data: Exercise[] }>(`/clients/${clientId}/exercises`);

    return data.data;
}

export async function createExercise(clientId: number, annee: number): Promise<Exercise> {
    const { data } = await api.post<{ data: Exercise }>(`/clients/${clientId}/exercises`, { annee });

    return data.data;
}

export async function closeExercise(id: number): Promise<Exercise> {
    const { data } = await api.post<{ data: Exercise }>(`/exercises/${id}/cloture`);

    return data.data;
}

export async function reopenExercise(id: number, reason: string): Promise<Exercise> {
    const { data } = await api.post<{ data: Exercise }>(`/exercises/${id}/reouverture`, { reason });

    return data.data;
}
