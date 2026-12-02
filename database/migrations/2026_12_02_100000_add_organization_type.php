<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Organisations de deux natures (02/12/2026) : « cabinet » (clients, dossiers clients, exercices,
     * dossiers permanents, archives) ou « entreprise » (organisation documentaire par service).
     * Les organisations existantes sont des cabinets. Un dossier peut appartenir à un service
     * (department_id) : organisation par service et validation par son responsable (entreprise).
     */
    public function up(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->string('type', 20)->default('cabinet')->after('code');
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('client_id')->constrained('departments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::table('compagnies', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
