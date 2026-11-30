import { ArrowRightLeft, Folder, FolderPlus, Inbox, Pencil } from 'lucide-react';
import { useEffect, useState } from 'react';

import { folderLabel } from '@/api/explorer';
import { FormAlert } from '@/components/form/FormAlert';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import type { TreeIndex } from '@/features/explorer/tree';
import { flatten } from '@/features/explorer/tree';

export type NameRequest = { mode: 'create' | 'rename'; folderId: number; title: string; text: string; value: string };

/** Nom d'un nouveau dossier ou nouveau nom (maquette : petite fenêtre « Nouveau sous-dossier »). */
export function FolderNameDialog({
    request,
    loading,
    error,
    onSubmit,
    onClose,
}: {
    request: NameRequest | null;
    loading: boolean;
    error: string | null;
    onSubmit: (name: string) => void;
    onClose: () => void;
}) {
    const [value, setValue] = useState('');
    const [local, setLocal] = useState<string | null>(null);

    useEffect(() => {
        setValue(request?.value ?? '');
        setLocal(null);
    }, [request]);

    const submit = () => {
        const name = value.trim().replace(/\s+/g, ' ');
        if (!name) return setLocal('Indiquez un nom.');
        if (/[\\/:*?"<>|]/.test(name)) return setLocal('Caractères interdits : \\ / : * ? " < > |');
        onSubmit(name);
    };

    return (
        <Modal
            open={request !== null}
            onClose={onClose}
            icon={request?.mode === 'rename' ? Pencil : FolderPlus}
            title={request?.title ?? ''}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose} disabled={loading}>
                        Annuler
                    </Button>
                    <Button onClick={submit} loading={loading}>
                        {request?.mode === 'rename' ? 'Renommer' : 'Créer'}
                    </Button>
                </>
            }
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <p className="mb-3 text-[13px] text-ink-2">{request?.text}</p>
                {(local ?? error) && <FormAlert tone="error">{local ?? error}</FormAlert>}
                <label className="block">
                    <span className="mb-[5px] block text-xs font-semibold text-ink-2">Nom du dossier</span>
                    <input
                        data-autofocus
                        value={value}
                        maxLength={120}
                        onChange={(event) => setValue(event.target.value)}
                        className="h-[38px] w-full rounded-[9px] border border-line bg-white px-3 text-[13.5px] focus:border-or focus:shadow-[0_0_0_3px_rgba(201,162,39,0.14)] focus:outline-none"
                    />
                </label>
            </form>
        </Modal>
    );
}

export type PickRequest = {
    title: string;
    text: string;
    /** Dossier impossible à choisir et la raison affichée. */
    reason: (folderId: number) => string | null;
};

/** Choix d'un dossier de destination (maquette : liste « Déplacer ici »). */
export function PickFolderDialog({
    request,
    index,
    loading,
    error,
    onPick,
    onClose,
}: {
    request: PickRequest | null;
    index: TreeIndex;
    loading: boolean;
    error: string | null;
    onPick: (folderId: number) => void;
    onClose: () => void;
}) {
    const [selected, setSelected] = useState<number | null>(null);

    useEffect(() => setSelected(null), [request]);

    return (
        <Modal
            open={request !== null}
            onClose={onClose}
            icon={ArrowRightLeft}
            size="lg"
            title={request?.title ?? ''}
            subtitle={request?.text}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose} disabled={loading}>
                        Annuler
                    </Button>
                    <Button onClick={() => selected !== null && onPick(selected)} disabled={selected === null} loading={loading}>
                        Déplacer ici
                    </Button>
                </>
            }
        >
            {error && <FormAlert tone="error">{error}</FormAlert>}
            <div role="listbox" aria-label="Dossiers de destination" className="grid max-h-[52vh] gap-px overflow-y-auto rounded-[10px] border border-line p-1.5">
                {flatten(index).map(({ folder, depth }) => {
                    const reason = request?.reason(folder.id) ?? null;
                    const Icon = folder.kind === 'inbox' ? Inbox : Folder;

                    return (
                        <button
                            key={folder.id}
                            type="button"
                            role="option"
                            aria-selected={selected === folder.id}
                            disabled={reason !== null}
                            onClick={() => setSelected(folder.id)}
                            style={{ paddingLeft: 8 + depth * 16 }}
                            className={`flex items-center gap-1.5 rounded-[7px] py-[7px] pr-2 text-left text-[13px] disabled:cursor-not-allowed disabled:text-ink-3 ${selected === folder.id ? 'bg-sable font-semibold text-ebene' : 'hover:bg-sable/50'}`}
                        >
                            <Icon aria-hidden="true" className="size-4 shrink-0 text-or-brun" />
                            <span className="min-w-0 flex-1 truncate">{folderLabel(folder)}</span>
                            {reason && <small className="shrink-0 text-[11px] text-ink-3">{reason}</small>}
                        </button>
                    );
                })}
            </div>
        </Modal>
    );
}
