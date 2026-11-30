import { RequirePermission } from '@/app/guards';
import { SettingsPage } from '@/features/settings/SettingsPage';

/** Paramètres de la compagnie, chargés à la demande (permission settings.manage, contrôlée aussi par l'API). */
export function Component() {
    return (
        <RequirePermission permission="settings.manage">
            <SettingsPage />
        </RequirePermission>
    );
}
