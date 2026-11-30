<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Droits sur les exercices annuels (lot 2.3, décisions du 27/11/2026).
 *
 * - Consultation : celle du client (ClientPolicy).
 * - Création manuelle : permission exercises.create ; le Responsable de Département
 *   n'agit que sur les clients suivis par son département (Q-10).
 * - Clôture et réouverture : permission exercises.close (Responsable GED, Directeur), sur un client visible.
 */
class ExercisePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Exercise $exercise): bool
    {
        return Gate::forUser($user)->allows('view', $exercise->client);
    }

    public function create(User $user, Client $client): bool
    {
        if (! $user->hasPermissionTo(PermissionName::ExercisesCreate->value)) {
            return false;
        }

        // Portée « département » : uniquement les clients suivis par son département.
        if ($user->hasDepartmentScope()) {
            return $user->department_id !== null
                && $client->departments()->whereKey($user->department_id)->exists();
        }

        return Gate::forUser($user)->allows('view', $client);
    }

    public function close(User $user, Exercise $exercise): bool
    {
        return $user->hasPermissionTo(PermissionName::ExercisesClose->value)
            && $this->view($user, $exercise);
    }

    public function reopen(User $user, Exercise $exercise): bool
    {
        return $this->close($user, $exercise);
    }
}
