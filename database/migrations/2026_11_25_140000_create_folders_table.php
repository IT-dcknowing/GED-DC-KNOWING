<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lot 2.2 : arborescence documentaire et modèle de dossier client (CDC section 4).
     *
     * `depth` est la profondeur absolue depuis la racine (les espaces sont au niveau 1).
     * `level` est le niveau relatif utilisé par la règle des 4 niveaux (Q-05) :
     * le dossier client vaut 1, le conteneur 01_CLIENTS vaut 0.
     */
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('folders')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('path', 512)->unique();
            $table->unsignedTinyInteger('depth');
            $table->unsignedTinyInteger('level');
            $table->string('kind', 20);
            $table->boolean('is_restricted')->default(false);
            $table->boolean('is_read_only')->default(false);
            $table->boolean('is_system')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['parent_id', 'name']);
            $table->index('client_id');
            $table->index('level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folders');
    }
};
