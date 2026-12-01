<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optimisation du 01/12/2026 : le journal d'activité est toujours lu par compagnie, du plus
     * récent au plus ancien ; l'index composite évite un tri de toute la table quand elle grossit.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['company_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'occurred_at']);
        });
    }
};
