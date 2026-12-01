<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paramètres (maquette : vSettings, décisions S1 à S4 du 30/11/2026) :
     * réglages par compagnie (dépôt, archivage, notifications) et désactivation des types (T5).
     */
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('compagnies')->cascadeOnDelete();
            $table->string('key', 60);
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });

        Schema::table('document_types', function (Blueprint $table) {
            // Un type désactivé disparaît du dépôt guidé ; il n'est jamais supprimé (T5).
            $table->boolean('is_active')->default(true)->after('requires_validation');
        });
    }

    public function down(): void
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
        Schema::dropIfExists('company_settings');
    }
};
