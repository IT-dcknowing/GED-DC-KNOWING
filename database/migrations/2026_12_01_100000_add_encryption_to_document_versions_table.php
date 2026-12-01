<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chiffrement des documents (exigence de sécurité du 01/12/2026) : format de chiffrement,
     * identifiant de la clé maîtresse, clé du fichier emballée, empreinte HMAC anti-doublon,
     * compagnie portée par la version (isolation, constat F4). L'empreinte SHA-256 en clair devient
     * facultative : elle n'est plus enregistrée pour les nouveaux fichiers (constat F3).
     */
    public function up(): void
    {
        Schema::table('document_versions', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('document_id')->constrained('compagnies')->cascadeOnDelete();
            $table->string('encryption', 30)->default('none')->after('storage_path');
            $table->string('key_id', 32)->nullable()->after('encryption');
            $table->text('wrapped_key')->nullable()->after('key_id');
            $table->char('content_hmac', 64)->nullable()->after('sha256')->index();
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->char('sha256', 64)->nullable()->change();
        });

        // Compagnie de chaque version existante, reprise du document.
        foreach (DB::table('documents')->select('id', 'company_id')->get() as $document) {
            DB::table('document_versions')->where('document_id', $document->id)->update(['company_id' => $document->company_id]);
        }
    }

    public function down(): void
    {
        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropIndex(['content_hmac']);
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn(['encryption', 'key_id', 'wrapped_key', 'content_hmac']);
        });
    }
};
