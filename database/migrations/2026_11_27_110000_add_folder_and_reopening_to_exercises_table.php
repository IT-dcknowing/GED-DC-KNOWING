<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exercices annuels (lot 2.3, décisions E1 à E4 du 27/11/2026).
     *
     * - folder_id : dossier de l'année sous B_EXERCICES, pour ne plus le retrouver par son seul nom ;
     * - reopened_* : dernière réouverture (l'historique complet reste dans le journal d'audit).
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('client_id')->constrained('folders')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable()->after('cloture_par');
            $table->foreignId('reopened_by')->nullable()->after('reopened_at')->constrained('users')->nullOnDelete();
            $table->string('reopen_reason', 500)->nullable()->after('reopened_by');
        });
    }

    public function down(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropConstrainedForeignId('folder_id');
            $table->dropColumn(['reopened_at', 'reopen_reason']);
        });
    }
};
