<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Traitements en arrière-plan (étape 3, décisions T1 à T6 du 01/12/2026) :
     * - texte extrait, CHIFFRÉ (clé de compagnie), et son état (en attente, indexé, sans texte...) ;
     * - valeurs comptables proposées (date, tiers, montant), appliquées seulement sur acceptation ;
     * - aperçu PDF d'un fichier Office, chiffré comme les fichiers (chemin, clé emballée) ;
     * - index de recherche : empreintes HMAC des mots, propres à la compagnie (aucun mot lisible).
     */
    public function up(): void
    {
        Schema::table('document_versions', function (Blueprint $table) {
            $table->string('text_status', 30)->default('en_attente')->after('scan_status');
            $table->longText('extracted_text')->nullable()->after('text_status');
            $table->json('suggested_fields')->nullable()->after('extracted_text');
            $table->string('preview_status', 30)->nullable()->after('suggested_fields');
            $table->string('preview_storage_path')->nullable()->after('preview_status');
            $table->string('preview_key_id', 32)->nullable()->after('preview_storage_path');
            $table->text('preview_wrapped_key')->nullable()->after('preview_key_id');
            $table->unsignedBigInteger('preview_size_bytes')->nullable()->after('preview_wrapped_key');
            $table->timestamp('processed_at')->nullable()->after('preview_size_bytes');
        });

        Schema::create('document_search_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('compagnies')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->char('token', 64);
            $table->index(['company_id', 'token']);
        });

        // Fichiers déjà déposés : à traiter (commande ged:documents-process).
        DB::table('document_versions')->update(['text_status' => 'en_attente']);
    }

    public function down(): void
    {
        Schema::dropIfExists('document_search_tokens');

        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropColumn([
                'text_status', 'extracted_text', 'suggested_fields', 'preview_status', 'preview_storage_path',
                'preview_key_id', 'preview_wrapped_key', 'preview_size_bytes', 'processed_at',
            ]);
        });
    }
};
