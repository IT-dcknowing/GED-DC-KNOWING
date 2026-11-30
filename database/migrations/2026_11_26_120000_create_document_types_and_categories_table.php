<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Référentiels documentaires et nommage (lot 3.1, CDC section 9, Q-07).
     *
     * Table document_types : types de documents (DECL, FACT, BIL, …).
     * Table document_categories : catégories (Pièces comptables, États financiers, …).
     * Relation : un type appartient à une catégorie.
     */
    public function up(): void
    {
        Schema::create('document_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // ex: PIECES, ETATS, DECLARATIONS
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_category_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10)->unique(); // ex: DECL, FACT, BIL
            $table->string('name', 120);
            $table->boolean('requires_validation')->default(false); // soumis à validation (lot 4.1)
            $table->string('file_extensions', 255)->nullable(); // ex: pdf,jpg,png
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('document_category_id');
            $table->index('requires_validation');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('document_categories');
    }
};
