<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\Organisation\DocumentReferentialService;
use Illuminate\Database\Seeder;

/**
 * Référentiels documentaires (Q-07, T2) : liste type posée pour chaque compagnie.
 *
 * Données de référence validées le 27/11/2026, pas des données de démonstration.
 * Relançable : aucun doublon, les types déjà présents ne sont pas modifiés.
 */
class DocumentReferentialsSeeder extends Seeder
{
    public function run(DocumentReferentialService $referential): void
    {
        Company::query()->orderBy('id')->pluck('id')->each(fn (int $id) => $referential->seedForCompany($id));
    }
}
