<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exercices annuels (lot 2.3, CDC section 3, RG-06).
     * Un exercice par client et par année civile.
     */
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->string('statut', 20)->default('actif'); // actif, cloture, archive
            $table->date('date_cloture')->nullable();
            $table->foreignId('cloture_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['client_id', 'annee']);
            $table->index('statut');
            $table->index('annee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercises');
    }
};
