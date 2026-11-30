import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

import { fetchCurrentUser, type CurrentUser } from '@/api/auth';
import { removeOwnLogo, uploadOwnLogo } from '@/api/companies';
import { renderApp } from '@/test/renderWithRouter';

vi.mock('@/api/auth', () => ({
    fetchCurrentUser: vi.fn(),
    login: vi.fn(),
    logout: vi.fn(),
    changePassword: vi.fn(),
    forgotPassword: vi.fn(),
    resetPassword: vi.fn(),
}));

vi.mock('@/api/companies', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/api/companies')>()),
    uploadOwnLogo: vi.fn(),
    removeOwnLogo: vi.fn(),
}));

const PATH = '/parametres';
const LAZY = { timeout: 10000 };

const ADMIN: CurrentUser = {
    id: 2,
    name: 'Admin DCK',
    email: 'admin@dck.test',
    role: { key: 'admin_compagnie', label: 'Administrateur de compagnie' },
    permissions: ['settings.manage', 'users.manage'],
    department: null,
    company: { id: 1, code: 'DCK', name: 'DC-KNOWING', logo_url: null },
    must_change_password: false,
    last_login_at: null,
};

beforeAll(() => {
    // jsdom ne fournit pas les adresses d'aperçu des fichiers.
    URL.createObjectURL = vi.fn(() => 'blob:apercu');
    URL.revokeObjectURL = vi.fn();
});

beforeEach(() => {
    vi.mocked(fetchCurrentUser).mockReset().mockResolvedValue(ADMIN);
    vi.mocked(uploadOwnLogo).mockReset().mockResolvedValue('/api/v1/company/logo?v=1');
    vi.mocked(removeOwnLogo).mockReset().mockResolvedValue(undefined);
});

function fileInput(): HTMLInputElement {
    return document.querySelector('input[type="file"]') as HTMLInputElement;
}

describe('paramètres de la compagnie : logo', () => {
    it('affiche un aperçu avant validation puis enregistre le logo', async () => {
        renderApp(PATH);

        expect(await screen.findByRole('heading', { level: 1, name: 'Paramètres' }, LAZY)).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Paramètres' })[0]).toHaveAttribute('href', PATH);
        const card = screen.getByRole('heading', { name: 'Logo de la compagnie' }).closest('section') as HTMLElement;
        expect(within(card).getByText('Aucun logo')).toBeInTheDocument();

        const logo = new File(['png'], 'logo.png', { type: 'image/png' });
        fireEvent.change(fileInput(), { target: { files: [logo] } });

        expect(await within(card).findByText('Aperçu : le logo n’est pas encore enregistré.')).toBeInTheDocument();
        expect(within(card).getByAltText('Aperçu du nouveau logo')).toHaveAttribute('src', 'blob:apercu');
        expect(uploadOwnLogo).not.toHaveBeenCalled();

        await userEvent.click(within(card).getByRole('button', { name: 'Enregistrer le logo' }));
        await waitFor(() => expect(uploadOwnLogo).toHaveBeenCalledWith(logo));
        expect(await screen.findByText('Logo enregistré.')).toBeInTheDocument();
    }, 15000);

    it('refuse un SVG sans appeler le serveur', async () => {
        renderApp(PATH);

        await screen.findByRole('heading', { level: 1, name: 'Paramètres' }, LAZY);
        fireEvent.change(fileInput(), { target: { files: [new File(['<svg/>'], 'logo.svg', { type: 'image/svg+xml' })] } });

        expect(await screen.findByText('Le logo doit être une image PNG, JPG ou WebP.')).toBeInTheDocument();
        expect(uploadOwnLogo).not.toHaveBeenCalled();
    }, 15000);

    it('retire le logo après confirmation', async () => {
        vi.mocked(fetchCurrentUser).mockResolvedValue({ ...ADMIN, company: { ...ADMIN.company!, logo_url: '/api/v1/company/logo?v=1' } });
        renderApp(PATH);

        await userEvent.click(await screen.findByRole('button', { name: 'Retirer le logo' }, LAZY));
        expect(removeOwnLogo).not.toHaveBeenCalled();
        await userEvent.click(screen.getByRole('button', { name: 'Confirmer le retrait' }));

        await waitFor(() => expect(removeOwnLogo).toHaveBeenCalled());
        expect(await screen.findByText('Logo retiré.')).toBeInTheDocument();
    }, 15000);
});
