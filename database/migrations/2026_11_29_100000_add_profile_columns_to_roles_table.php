<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Étape D, décision M3 : des rôles composés depuis l'interface.
     *
     * - label, description : affichés dans l'écran des groupes ;
     * - is_system : les 8 rôles définis dans le code, impossibles à supprimer, code figé ;
     * - scope : portée du rôle, qui remplace les tests sur l'identité du rôle
     *   (cabinet = toute la compagnie, departement = son département, nominatif = accès explicites).
     * Les valeurs des rôles système sont posées par RolesAndPermissionsSeeder.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 120)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->string('scope', 20)->default('nominatif');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'is_system', 'scope']);
        });
    }
};
