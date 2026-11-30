import { zodResolver } from '@hookform/resolvers/zod';
import { Mail, User as UserIcon, UserPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

import type { AdminUser } from '@/api/admin';
import type { Company } from '@/api/companies';
import { FormAlert } from '@/components/form/FormAlert';
import { IconInput } from '@/components/form/IconInput';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { useCreateCompanyAdministrator } from '@/features/admin/companies/useCompaniesModule';
import { applyServerErrors } from '@/lib/serverErrors';

const schema = z.object({
    name: z.string().trim().min(2, 'Saisissez le nom complet (2 caractères minimum).').max(255, 'Nom trop long.'),
    email: z.string().trim().min(1, 'Saisissez l’adresse e-mail.').pipe(z.email('Cette adresse e-mail n’est pas valide.')),
});

type FormValues = z.infer<typeof schema>;

type CompanyAdministratorDialogProps = {
    /** null : fenêtre fermée. */
    company: Company | null;
    onClose: () => void;
    onCreated: (user: AdminUser, temporaryPassword: string) => void;
};

/** Création de l'administrateur d'une compagnie par le Super Administrateur (décision M1). */
export function CompanyAdministratorDialog({ company, onClose, onCreated }: CompanyAdministratorDialogProps) {
    const mutation = useCreateCompanyAdministrator();
    const [serverError, setServerError] = useState<string | null>(null);

    const {
        register,
        handleSubmit,
        reset,
        setError,
        formState: { errors },
    } = useForm<FormValues>({ resolver: zodResolver(schema) });

    useEffect(() => {
        if (!company) return;
        setServerError(null);
        reset({ name: '', email: '' });
    }, [company, reset]);

    const onSubmit = handleSubmit((values) => {
        if (!company) return;
        setServerError(null);
        mutation.mutate(
            { companyId: company.id, payload: values },
            {
                onSuccess: ({ user, temporaryPassword }) => onCreated(user, temporaryPassword),
                onError: (error) => setServerError(applyServerErrors(error, setError, ['name', 'email'] as const)),
            },
        );
    });

    return (
        <Modal
            open={company !== null}
            onClose={onClose}
            icon={UserPlus}
            tone="gold"
            title="Ajouter un administrateur"
            subtitle={company ? `${company.code} · ${company.name}` : undefined}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose} disabled={mutation.isPending}>
                        Annuler
                    </Button>
                    <Button type="submit" form="company-admin-form" loading={mutation.isPending} icon={<UserPlus aria-hidden="true" className="size-4" />}>
                        Créer l’administrateur
                    </Button>
                </>
            }
        >
            <form id="company-admin-form" onSubmit={onSubmit} noValidate>
                {serverError && <FormAlert tone="error">{serverError}</FormAlert>}
                <FormAlert tone="info">
                    L’administrateur gère les comptes, les départements, les clients et les référentiels de sa compagnie. Un mot
                    de passe temporaire sera affiché une seule fois ; il devra être remplacé à la première connexion.
                </FormAlert>
                <div className="grid gap-x-3 sm:grid-cols-2">
                    <IconInput label="Nom complet *" icon={UserIcon} autoComplete="off" data-autofocus error={errors.name?.message} {...register('name')} />
                    <IconInput label="Adresse e-mail professionnelle *" icon={Mail} type="email" autoComplete="off" error={errors.email?.message} {...register('email')} />
                </div>
            </form>
        </Modal>
    );
}
