<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Circuit de validation (maquette : vValidations, décisions du 30/11/2026) :
     * brouillon, en attente, en cours de vérification, validé, rejeté (motif obligatoire).
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('validator_id')->nullable()->after('depositor_id')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('validator_id');
            $table->timestamp('decided_at')->nullable()->after('submitted_at');
            $table->string('reject_reason', 500)->nullable()->after('decided_at');
            $table->index(['company_id', 'status']);
        });

        // Historique des décisions : soumission, prise en charge, approbation, rejet.
        Schema::create('document_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('compagnies')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('reason', 500)->nullable();
            $table->unsignedSmallInteger('version_number');
            $table->timestamp('created_at')->nullable();

            $table->index(['document_id', 'created_at']);
        });

        // Documents déjà déposés dont le type demande une validation : ils entrent dans le circuit.
        DB::table('documents')
            ->where('status', 'depose')
            ->whereIn('document_type_id', DB::table('document_types')->where('requires_validation', true)->select('id'))
            ->update(['status' => 'attente', 'submitted_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        DB::table('documents')->whereIn('status', ['brouillon', 'attente', 'verification', 'valide', 'rejete'])->update(['status' => 'depose']);
        Schema::dropIfExists('document_decisions');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'status']);
            $table->dropConstrainedForeignId('validator_id');
            $table->dropColumn(['submitted_at', 'decided_at', 'reject_reason']);
        });
    }
};
