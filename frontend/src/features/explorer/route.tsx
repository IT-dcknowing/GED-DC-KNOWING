import { ExplorerPage } from '@/features/explorer/ExplorerPage';

/**
 * Point d'entrée chargé à la demande. Le serveur ne renvoie que les dossiers et documents
 * visibles par le compte.
 */
export function Component() {
    return <ExplorerPage />;
}
