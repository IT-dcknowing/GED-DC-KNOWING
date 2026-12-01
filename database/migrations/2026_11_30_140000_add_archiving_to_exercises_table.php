<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Archivage contrôlé des exercices (maquette : vArchives, RG-11, RG-12, décisions A1 à A4) :
     * proposition par un compte habilité, confirmation par un autre compte, lecture seule,
     * réouverture exceptionnelle motivée (l'exercice redevient clôturé).
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->foreignId('archive_proposed_by')->nullable()->after('cloture_par')->constrained('users')->nullOnDelete();
            $table->timestamp('archive_proposed_at')->nullable()->after('archive_proposed_by');
            $table->foreignId('archived_by')->nullable()->after('archive_proposed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->after('archived_by');
        });
    }

    public function down(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archive_proposed_by');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['archive_proposed_at', 'archived_at']);
        });
    }
};
