<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quota de stockage par compagnie (étape 2, décision B4 du 01/12/2026), en gigaoctets.
     * Vide : illimité. L'espace utilisé est la somme des tailles en clair de toutes les versions.
     */
    public function up(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->unsignedInteger('storage_quota_gb')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->dropColumn('storage_quota_gb');
        });
    }
};
