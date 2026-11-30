<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dépôt et stockage sécurisés (lot 3.2, décisions D1 à D5, Q-03, Q-04, X3, X4).
     *
     * `documents` : la fiche du document (type, tiers, libellé, montant, dossier, statut).
     * `document_versions` : un fichier par version ; un nouveau fichier crée une version (RG-09).
     *
     * Correction directe de la migration du 26/11, jamais exécutée (D1). Sur la base locale, une
     * table `documents` vide avait été créée hors migration : elle est remplacée si elle est vide.
     */
    public function up(): void
    {
        if (Schema::hasTable('documents') && ! Schema::hasTable('document_versions')) {
            if (DB::table('documents')->exists()) {
                throw new RuntimeException('Une table documents non vide existe hors migration : à reprendre à la main.');
            }
            Schema::drop('documents');
        }

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('compagnies')->cascadeOnDelete();
            $table->string('space', 10)->default('client');
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('folder_id')->constrained('folders')->restrictOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stored_name', 255);
            $table->string('label', 160);
            $table->string('tiers', 120)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->date('document_date');
            $table->string('status', 20)->default('depose');
            // Pas de clé étrangère : documents et versions se référencent mutuellement.
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedSmallInteger('versions_count')->default(1);
            $table->foreignId('depositor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'folder_id']);
            $table->index(['company_id', 'client_id']);
            $table->index('deleted_at');
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->string('stored_name', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->string('extension', 10);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->index();
            $table->string('storage_path', 255);
            // D3 : en_analyse, sain, infecte, non_analyse (pas d'antivirus en local).
            $table->string('scan_status', 20)->default('non_analyse');
            $table->foreignId('uploader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['document_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
