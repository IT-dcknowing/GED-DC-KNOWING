<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé perd immédiatement l'accès, même avec une session ouverte (règles E3, E4).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $companyDisabled = $user && $user->is_active && $user->belongsToInactiveCompany();

        if ($user && (! $user->is_active || $companyDisabled)) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json($companyDisabled ? [
                'message' => 'La compagnie de votre compte a été désactivée. Contactez l\'administrateur de la plateforme.',
                'code' => 'COMPANY_DISABLED',
            ] : [
                'message' => 'Votre compte a été désactivé. Contactez l\'administrateur de la GED.',
                'code' => 'ACCOUNT_DISABLED',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
