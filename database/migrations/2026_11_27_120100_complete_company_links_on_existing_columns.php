<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Correctif de l'étape A.
     *
     * Sur certaines bases, des colonnes `company_id` avaient été ajoutées hors migration (26 et 27/11),
     * sans clé étrangère. La migration 2026_11_27_120000 ne les avait alors ni rattachées à
     * « DC-KNOWING », ni reliées à la table `compagnies`. Ce correctif est rejouable sans effet sur
     * une base déjà correcte.
     */
    private const TABLES = [
        'users', 'departments', 'clients', 'folders', 'exercises', 'access_grants',
        'document_categories', 'document_types', 'delegations', 'audit_logs',
    ];

    public function up(): void
    {
        $companyId = DB::table('compagnies')->where('code', 'DCK')->value('id');

        if ($companyId === null) {
            return;
        }

        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'company_id')) {
                continue;
            }

            $query = DB::table($tableName)->whereNull('company_id');

            if ($tableName === 'users') {
                // Les Super Administrateurs restent des comptes globaux, sans compagnie (M1).
                $superAdmins = DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('roles.name', 'super_admin')
                    ->pluck('model_has_roles.model_id');
                $query->whereNotIn('id', $superAdmins);
            }

            $query->update(['company_id' => $companyId]);

            if (DB::getDriverName() === 'mysql' && ! $this->hasCompanyForeignKey($tableName)) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreign('company_id')->references('id')->on('compagnies')->restrictOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        // Aucun retour : les rattachements et les clés étrangères font partie du socle multi-compagnies.
    }

    private function hasCompanyForeignKey(string $tableName): bool
    {
        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $tableName)
            ->where('COLUMN_NAME', 'company_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->exists();
    }
};
