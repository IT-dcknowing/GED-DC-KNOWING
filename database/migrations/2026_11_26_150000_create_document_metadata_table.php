<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Retirée par la décision D1 du 27/11/2026 (jamais exécutée) : les métadonnées sont des
     * colonnes de la table documents (type, tiers, libellé, montant, date). Laissée sans effet
     * pour ne supprimer aucun fichier.
     */
    public function up(): void {}

    public function down(): void {}
};
