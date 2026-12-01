import { zodResolver } from '@hookform/resolvers/zod';
import { useQueryClient } from '@tanstack/react-query';
import { Building, FileText, HardDrive, Hash, Landmark, Mail, MapPin, Phone, Save } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

import { removeCompanyLogo, uploadCompanyLogo, type Company, type CompanyPayload } from '@/api/companies';
import { FormAlert } from '@/components/form/FormAlert';
import { IconInput } from '@/components/form/IconInput';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { LogoUploader } from '@/features/admin/companies/LogoUploader';
import { useCreateCompany, useUpdateCompany } from '@/features/admin/companies/useCompaniesModule';
import { applyServerErrors } from '@/lib/serverErrors';

const schema = z.object({
    code: z.string().trim(),
    name: z.string().trim().min(2, 'Saisissez le nom de la compagnie (2 caractères minimum).').max(160, 'Nom trop long (160 caractères maximum).'),
    rccm: z.string().trim().max(60, 'RCCM trop long (60 caractères maximum).'),
    dfe: z.string().trim().max(60, 'Numéro DFÉ trop long (60 caractères maximum).'),
    address: z.string().trim().max(255, 'Adresse trop longue (255 caractères maximum).'),
    phone: z.string().trim().max(40, 'Téléphone trop long (40 caractères maximum).'),
    email: z.union([z.literal(''), z.string().trim().pipe(z.email('Cette adresse e-mail n’est pas valide.'))]),
    // Quota de stockage en Go (décision B4) : vide pour illimité.
    storage_quota_gb: z.string().trim().regex(/^(|[1-9][0-9]{0,4})$/, 'Saisissez un nombre entier de Go (1 à 99 999), ou laissez vide pour illimité.'),
});

type FormValues = z.infer<typeof schema>;

const FIELDS = ['code', 'name', 'rccm', 'dfe', 'address', 'phone', 'email', 'storage_quota_gb'] as const;

type CompanyFormDialogProps = {
    /** undefined : fenêtre fermée ; null : création ; compagnie : modification. */
    company: Company | null | undefined;
    onClose: () => void;
    onSaved: (company: Company, created: boolean) => void;
};

function blankToNull(value: string): string | null {
    return value.trim() === '' ? null : value.trim();
}

/** Création ou modification d'une compagnie (étape A). Le code est saisi une fois, puis figé. */
export function CompanyFormDialog({ company, onClose, onSaved }: CompanyFormDialogProps) {
    const open = company !== undefined;
    const editing = company ?? null;
    const createMutation = useCreateCompany();
    const updateMutation = useUpdateCompany();
    const [serverError, setServerError] = useState<string | null>(null);
    const [logoUrl, setLogoUrl] = useState<string | null>(null);
    const queryClient = useQueryClient();

    const {
        register,
        handleSubmit,
        reset,
        setError,
        formState: { errors },
    } = useForm<FormValues>({ resolver: zodResolver(schema) });

    useEffect(() => {
        if (!open) return;
        setServerError(null);
        setLogoUrl(editing?.logo_url ?? null);
        reset({
            code: editing?.code ?? '',
            name: editing?.name ?? '',
            rccm: editing?.rccm ?? '',
            dfe: editing?.dfe ?? '',
            address: editing?.address ?? '',
            phone: editing?.phone ?? '',
            email: editing?.email ?? '',
            storage_quota_gb: editing?.storage_quota_gb ? String(editing.storage_quota_gb) : '',
        });
    }, [open, editing, reset]);

    const pending = createMutation.isPending || updateMutation.isPending;

    const onSubmit = handleSubmit((values) => {
        setServerError(null);

        if (!editing && !/^[A-Za-z0-9]{2,10}$/.test(values.code)) {
            setError('code', { type: 'manual', message: 'Le code contient 2 à 10 lettres ou chiffres (ex. DCK).' });
            return;
        }

        const payload: CompanyPayload = {
            name: values.name,
            rccm: blankToNull(values.rccm),
            dfe: blankToNull(values.dfe),
            address: blankToNull(values.address),
            phone: blankToNull(values.phone),
            email: blankToNull(values.email),
            storage_quota_gb: values.storage_quota_gb === '' ? null : Number(values.storage_quota_gb),
        };
        const onError = (error: unknown) => setServerError(applyServerErrors(error, setError, FIELDS));

        if (editing) {
            updateMutation.mutate({ id: editing.id, payload }, { onSuccess: (saved) => onSaved(saved, false), onError });
        } else {
            createMutation.mutate({ ...payload, code: values.code.toUpperCase() }, { onSuccess: (saved) => onSaved(saved, true), onError });
        }
    });

    return (
        <Modal
            open={open}
            onClose={onClose}
            icon={Building}
            tone="gold"
            size="lg"
            title={editing ? 'Modifier la compagnie' : 'Nouvelle compagnie'}
            subtitle={editing ? `${editing.code} · ${editing.name}` : 'Son arborescence et ses référentiels seront créés automatiquement'}
            note="Action journalisée."
            footer={
                <>
                    <Button variant="secondary" onClick={onClose} disabled={pending}>
                        Annuler
                    </Button>
                    <Button type="submit" form="company-form" loading={pending} icon={<Save aria-hidden="true" className="size-4" />}>
                        {editing ? 'Enregistrer' : 'Créer la compagnie'}
                    </Button>
                </>
            }
        >
            <form id="company-form" onSubmit={onSubmit} noValidate>
                {serverError && <FormAlert tone="error">{serverError}</FormAlert>}

                <FormAlert tone="info">
                    {editing
                        ? 'Le code de la compagnie est définitif et ne peut pas être modifié.'
                        : 'La compagnie reçoit son arborescence (00_DIRECTION à 99_ARCHIVES) et la liste type des types documentaires. Créez ensuite son administrateur.'}
                </FormAlert>

                <div className="grid gap-x-3 sm:grid-cols-[180px_1fr]">
                    <IconInput
                        label="Code *"
                        icon={Hash}
                        placeholder="Ex. DCK"
                        maxLength={10}
                        disabled={editing !== null}
                        style={{ textTransform: 'uppercase' }}
                        error={errors.code?.message}
                        {...register('code')}
                    />
                    <IconInput label="Nom de la compagnie *" icon={Building} placeholder="Ex. DC-KNOWING" data-autofocus error={errors.name?.message} {...register('name')} />
                </div>

                <div className="grid gap-x-3 sm:grid-cols-2">
                    <IconInput label="RCCM" icon={FileText} placeholder="CI-ABJ-2026-B-00000" error={errors.rccm?.message} {...register('rccm')} />
                    <IconInput label="Numéro DFÉ" icon={Landmark} placeholder="0000000 X 0" error={errors.dfe?.message} {...register('dfe')} />
                </div>

                <IconInput label="Adresse" icon={MapPin} placeholder="Commune, quartier, ville" error={errors.address?.message} {...register('address')} />

                <div className="grid gap-x-3 sm:grid-cols-2">
                    <IconInput label="Téléphone" icon={Phone} error={errors.phone?.message} {...register('phone')} />
                    <IconInput label="E-mail" icon={Mail} type="email" error={errors.email?.message} {...register('email')} />
                </div>

                <div className="grid gap-x-3 sm:grid-cols-2">
                    <IconInput
                        label="Quota de stockage (Go)"
                        icon={HardDrive}
                        inputMode="numeric"
                        placeholder="Vide : illimité"
                        error={errors.storage_quota_gb?.message}
                        {...register('storage_quota_gb')}
                    />
                    <p className="mt-[22px] text-[12px] leading-snug text-ink-3">
                        Taille réelle des fichiers, toutes versions et corbeille comprises. Au-delà, les dépôts sont refusés ; les Responsables GED sont prévenus à 80 %.
                    </p>
                </div>
            </form>

            {editing && (
                <section aria-label="Logo de la compagnie" className="mt-1 border-t border-line-soft pt-3.5">
                    <h3 className="mb-2.5 text-[11px] font-extrabold tracking-[1px] text-ebene uppercase">Logo de la compagnie</h3>
                    <LogoUploader
                        currentUrl={logoUrl}
                        onUpload={async (file) => setLogoUrl(await uploadCompanyLogo(editing.id, file))}
                        onRemove={async () => {
                            await removeCompanyLogo(editing.id);
                            setLogoUrl(null);
                        }}
                        onChanged={() => void queryClient.invalidateQueries({ queryKey: ['companies'] })}
                    />
                </section>
            )}
        </Modal>
    );
}
