<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modules selon la nature de l'organisation (02/12/2026) : une route d'un module absent du type de
 * l'organisation du compte (par exemple les Clients pour une entreprise) est refusée, quel que soit
 * le rôle. L'interface masque déjà ces modules ; ce contrôle garantit le refus côté serveur.
 *
 * Les comptes de la plateforme (sans organisation) ne sont pas concernés ici.
 */
class EnsureOrganizationModule
{
    /** Préfixe du nom de route => module. */
    public const ROUTE_MODULES = [
        'api.v1.clients.' => 'clients',
        'api.v1.exercises.' => 'exercises',
        'api.v1.archives.' => 'archives',
        'api.v1.permanent-folders.' => 'permanent',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->user()?->company;
        $name = (string) $request->route()?->getName();

        if ($company !== null) {
            foreach (self::ROUTE_MODULES as $prefix => $module) {
                if (str_starts_with($name, $prefix) && ! $company->hasModule($module)) {
                    return response()->json([
                        'message' => 'Cette fonctionnalité n\'est pas disponible pour une organisation de type « '.$company->organizationType()->label().' ».',
                        'code' => 'MODULE_UNAVAILABLE',
                    ], Response::HTTP_FORBIDDEN);
                }
            }
        }

        return $next($request);
    }
}
