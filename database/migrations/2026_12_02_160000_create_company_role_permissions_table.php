<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Droits des groupes propres à chaque organisation (02/12/2026) : l'Administrateur d'une
 * organisation adapte les droits d'un groupe pour sa seule organisation. Sans ligne, le groupe
 * garde les droits du catalogue commun, tenu par le Super Administrateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('compagnies')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained(config('permission.table_names.roles', 'roles'))->cascadeOnDelete();
            $table->json('permissions');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_role_permissions');
    }
};
