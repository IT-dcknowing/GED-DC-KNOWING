import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { fetchCurrentUser, type CurrentUser } from '@/api/auth';
import {
    deleteDocument,
    depositDocuments,
    fetchTree,
    listDocuments,
    listDocumentTypes,
    listExplorerClients,
    listTrash,
    restoreDocument,
    type ExplorerDocument,
    type ExplorerFolder,
} from '@/api/explorer';
import { renderApp } from '@/test/renderWithRouter';

vi.mock('@/api/auth', () => ({
    fetchCurrentUser: vi.fn(),
    login: vi.fn(),
    logout: vi.fn(),
    changePassword: vi.fn(),
    forgotPassword: vi.fn(),
    resetPassword: vi.fn(),
}));

vi.mock('@/api/explorer', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/api/explorer')>()),
    listExplorerClients: vi.fn(),
    fetchTree: vi.fn(),
    listDocumentTypes: vi.fn(),
    listDocuments: vi.fn(),
    depositDocuments: vi.fn(),
    deleteDocument: vi.fn(),
    restoreDocument: vi.fn(),
    listTrash: vi.fn(),
}));

const LAZY = { timeout: 10000 };
const PATH = '/explorateur';

const USER: CurrentUser = {
    id: 4,
    name: 'Awa Koné',
    email: 'a.kone@exemple.test',
    role: { key: 'resp_ged', label: 'Responsable GED' },
    permissions: ['documents.upload', 'documents.download', 'folders.create'],
    department: null,
    company: { id: 1, code: 'DCK', name: 'DC-KNOWING' },
    must_change_password: false,
    last_login_at: null,
};

const can = { add_folder: true, rename: true, move: false, delete: false };
const f = (id: number, parent: number | null, name: string, extra: Partial<ExplorerFolder> = {}): ExplorerFolder => ({
    id,
    parent_id: parent,
    name,
    code: null,
    kind: 'category',
    model_key: null,
    level: 1,
    restricted: false,
    read_only: false,
    custom: false,
    documents_count: 0,
    accepts_documents: true,
    can,
    ...extra,
});

const TREE: ExplorerFolder[] = [
    f(1, null, 'CLI-0042 KANGA DISTRIBUTION', { kind: 'client', level: 0, accepts_documents: false, can: { ...can, rename: false } }),
    f(2, 1, 'À classer', { kind: 'inbox', model_key: 'inbox', documents_count: 2, can: { ...can, add_folder: false, rename: false } }),
    f(3, 1, '00_PERMANENT', { kind: 'permanent', code: null, model_key: 'perm', accepts_documents: false, can: { ...can, rename: false } }),
    f(4, 3, 'Juridique', { code: '01', model_key: 'perm/jur', level: 2 }),
    f(5, 1, 'EX_2026', { kind: 'exercise', model_key: 'ex', accepts_documents: false, can: { ...can, rename: false } }),
    f(6, 5, 'Pièces comptables', { code: '01', model_key: 'ex/pc', level: 2 }),
    f(7, 6, 'Achats', { code: '01', model_key: 'ex/pc/ach', level: 3, documents_count: 1 }),
];

const DOC: ExplorerDocument = {
    id: 11,
    name: '2026-03-15_CLI-0042_FACT-ACH_Orange-CI_Abonnement-fibre-mars.pdf',
    label: 'Abonnement fibre mars',
    tiers: 'Orange CI',
    amount: 45000,
    document_date: '2026-03-15',
    status: 'depose',
    space: 'client',
    folder_id: 7,
    client: { id: 1, code: 'CLI-0042', name: 'KANGA DISTRIBUTION' },
    type: { id: 1, code: 'FACT-ACH', name: 'Facture fournisseur (achat)' },
    depositor: 'Awa Koné',
    deposited_at: '2026-04-02T10:00:00+00:00',
    versions_count: 1,
    file: { extension: 'pdf', mime_type: 'application/pdf', size_bytes: 120000, original_name: 'scan.pdf', scan_status: 'non_analyse', previewable: true },
    can: { download: true, move: true, delete: true, restore: false },
};

beforeEach(() => {
    vi.mocked(fetchCurrentUser).mockReset().mockResolvedValue(USER);
    vi.mocked(listExplorerClients).mockReset().mockResolvedValue({
        clients: [{ id: 1, code: 'CLI-0042', name: 'KANGA DISTRIBUTION', inbox_count: 2, exercises: [2026] }],
        cabinet: true,
    });
    vi.mocked(fetchTree).mockReset().mockResolvedValue({ folders: TREE, meta: { max_level: 4, can_upload: true, can_manage_folders: true } });
    vi.mocked(listDocumentTypes).mockReset().mockResolvedValue([
        { id: 1, code: 'FACT-ACH', name: 'Facture fournisseur (achat)', group: 'Pièces comptables', space: 'client', target: 'ex/pc/ach', cabinet_only: false, requires_validation: false },
        { id: 2, code: 'NC', name: 'Je ne sais pas (À classer)', group: 'Autre', space: 'client', target: 'inbox', cabinet_only: false, requires_validation: false },
    ]);
    vi.mocked(listDocuments).mockReset().mockResolvedValue([DOC]);
    vi.mocked(depositDocuments).mockReset();
    vi.mocked(deleteDocument).mockReset().mockResolvedValue();
    vi.mocked(restoreDocument).mockReset();
    vi.mocked(listTrash).mockReset().mockResolvedValue([]);
});

describe('Explorateur documentaire', () => {
    it('présente les deux espaces, les clients et le dossier du client', async () => {
        renderApp(PATH);

        expect(await screen.findByRole('heading', { level: 1, name: 'Explorateur documentaire' }, LAZY)).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: /Espace Clients/ })).toHaveAttribute('aria-selected', 'true');
        expect(await screen.findByRole('tab', { name: 'Espace Cabinet' })).toBeInTheDocument();
        expect(within(screen.getByRole('list', { name: 'Clients' })).getByText('KANGA DISTRIBUTION')).toBeInTheDocument();

        const tree = await screen.findByRole('tree', { name: 'Arborescence' });
        expect(within(tree).getByText('À classer')).toBeInTheDocument();
        expect(within(tree).getByText('00_PERMANENT')).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Explorateur documentaire' })[0]).toHaveAttribute('href', PATH);
    }, 20000);

    it('ouvre une rubrique, affiche ses documents et la fiche du document', async () => {
        const user = userEvent.setup();
        renderApp(PATH);

        const tree = await screen.findByRole('tree', { name: 'Arborescence' }, LAZY);
        await user.click(within(tree).getByRole('button', { name: '01 Achats' }));

        expect(await screen.findByRole('heading', { level: 2, name: '01 Achats' })).toBeInTheDocument();
        await user.click(await screen.findByRole('button', { name: DOC.name }));

        const sheet = screen.getByRole('complementary', { name: 'Fiche du document' });
        expect(within(sheet).getByText('Orange CI')).toBeInTheDocument();
        expect(within(sheet).getByText('45 000 FCFA')).toBeInTheDocument();
        expect(within(sheet).getByRole('link', { name: /Télécharger/ })).toHaveAttribute('href', '/api/v1/documents/11/download');
    }, 20000);

    it('propose le type et le nom calculé au dépôt depuis la rubrique', async () => {
        const user = userEvent.setup();
        vi.mocked(depositDocuments).mockResolvedValue({ documents: [DOC], folderId: 7 });
        renderApp(PATH);

        const tree = await screen.findByRole('tree', { name: 'Arborescence' }, LAZY);
        await user.click(within(tree).getByRole('button', { name: '01 Achats' }));
        await user.click(await screen.findByRole('button', { name: 'Déposer' }));

        const dialog = await screen.findByRole('dialog', { name: 'Déposer un document' });
        await waitFor(() => expect(within(dialog).getByText('KANGA DISTRIBUTION › EX_2026 › 01 Pièces comptables › 01 Achats', { exact: false })).toBeInTheDocument());

        await user.type(within(dialog).getByPlaceholderText('ex. Orange CI'), 'Orange CI');
        await user.type(within(dialog).getByPlaceholderText('ex. Abonnement fibre mars'), 'Abonnement fibre mars');
        expect(within(dialog).getByText(/_CLI-0042_FACT-ACH_Orange-CI_Abonnement-fibre-mars\.pdf$/)).toBeInTheDocument();

        await user.click(within(dialog).getByRole('button', { name: 'Déposer' }));
        expect(await within(dialog).findByText('Ajoutez au moins un fichier.')).toBeInTheDocument();

        const file = new File(['%PDF-1.4'], 'scan.pdf', { type: 'application/pdf' });
        await user.upload(dialog.querySelector('input[type="file"]') as HTMLInputElement, file);
        await user.click(within(dialog).getByRole('button', { name: 'Déposer' }));

        await waitFor(() => expect(depositDocuments).toHaveBeenCalled());
        const payload = vi.mocked(depositDocuments).mock.calls[0]![0];
        expect(payload).toMatchObject({ space: 'client', client_id: 1, document_type_id: 1, exercise: 2026, tiers: 'Orange CI' });
        expect(await screen.findByText('1 document(s) déposé(s)')).toBeInTheDocument();
    }, 30000);

    it('place un document dans la corbeille avec un motif, puis le restaure', async () => {
        const user = userEvent.setup();
        renderApp(PATH);

        const tree = await screen.findByRole('tree', { name: 'Arborescence' }, LAZY);
        await user.click(within(tree).getByRole('button', { name: '01 Achats' }));
        await user.click(await screen.findByRole('button', { name: DOC.name }));
        await user.click(within(screen.getByRole('complementary', { name: 'Fiche du document' })).getByRole('button', { name: 'Supprimer' }));

        const confirm = await screen.findByRole('dialog', { name: 'Supprimer le document ?' });
        await user.type(within(confirm).getByRole('textbox'), 'Doublon');
        await user.click(within(confirm).getByRole('button', { name: 'Supprimer' }));
        await waitFor(() => expect(deleteDocument).toHaveBeenCalledWith(11, 'Doublon'));
        expect(await screen.findByText('Document placé dans la corbeille')).toBeInTheDocument();

        const trashed = { ...DOC, deleted_at: '2026-11-30T09:00:00+00:00', deleted_by: 'Awa Koné', can: { download: false, move: false, delete: false, restore: true } };
        vi.mocked(listTrash).mockResolvedValue([trashed]);
        vi.mocked(restoreDocument).mockResolvedValue(DOC);
        await user.click(screen.getByRole('button', { name: 'Corbeille' }));

        const dialog = await screen.findByRole('dialog', { name: 'Corbeille' });
        const list = await within(dialog).findByRole('list', { name: 'Documents supprimés' });
        expect(within(list).getByText(/supprimé par Awa Koné/)).toBeInTheDocument();
        await user.click(within(list).getByRole('button', { name: 'Restaurer' }));
        await waitFor(() => expect(restoreDocument).toHaveBeenCalledWith(11));
        expect(await screen.findByText('Document restauré')).toBeInTheDocument();
    }, 30000);
});
