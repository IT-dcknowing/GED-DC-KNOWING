<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fiche d'identité de l'organisation (02/12/2026) : sigle, forme juridique, signataire et cachet,
 * en plus de la raison sociale, du RCCM, du DFE, des coordonnées et du logo existants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->string('short_name', 30)->nullable()->after('name');
            $table->string('legal_form', 60)->nullable()->after('short_name');
            $table->string('signatory_name', 120)->nullable()->after('email');
            $table->string('signatory_title', 120)->nullable()->after('signatory_name');
            $table->string('stamp_path')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->dropColumn(['short_name', 'legal_form', 'signatory_name', 'signatory_title', 'stamp_path']);
        });
    }
};
