<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une seule transaction par requête d'écriture de l'API (optimisation du 01/12/2026).
 *
 * Une action enregistrait plusieurs lignes validées séparément (la donnée, le journal, la
 * notification...) : autant de synchronisations du disque par le serveur MySQL. Regroupées, elles
 * n'en coûtent qu'une.
 *
 * Le comportement ne change pas : une erreur levée par un contrôleur est déjà transformée en
 * réponse (422, 403, 409...) par le routage avant de revenir ici, et la transaction est alors
 * validée comme avant. Ce qui était enregistré lors d'un refus (journal d'une connexion échouée,
 * compteur de verrouillage, virus détecté) l'est toujours. Les tâches de la file sont envoyées
 * après la validation (afterCommit).
 */
class SingleTransactionWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        return DB::transaction(fn () => $next($request));
    }
}
