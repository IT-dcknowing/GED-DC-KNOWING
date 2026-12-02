<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Socle multi-compagnies (étape A, décisions M1 à M3 du 27/11/2026).
     *
     * - complète la table `compagnies` (créée le 27/11, conservée) ;
     * - crée la compagnie « DC-KNOWING » et y rattache toutes les données existantes ;
     * - ajoute `company_id` aux tables métier ; les Super Administrateurs restent sans compagnie (comptes globaux) ;
     * - rend les codes et chemins uniques par compagnie, et non plus sur toute l'application.
     */
    private const TABLES = [
        'users', 'departments', 'clients', 'folders', 'exercises', 'access_grants',
        'document_categories', 'document_types', 'delegations', 'audit_logs',
    ];

    /** Unicités qui deviennent propres à chaque compagnie : table => colonne. */
    private const UNIQUES = [
        'departments' => 'code',
        'clients' => 'code',
        'folders' => 'path',
        'document_categories' => 'code',
        'document_types' => 'code',
    ];

    public function up(): void
    {
        Schema::table('compagnies', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->unique();
            $table->string('rccm', 60)->nullable();
            $table->string('dfe', 60)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Mise à niveau d'une base existante (avant le multi-compagnies) : ses données sont rattachées à
        // la compagnie « DC-KNOWING ». Installation neuve (aucune donnée) : aucune compagnie n'est
        // créée, la plateforme démarre vide et le Super Administrateur crée les organisations
        // (décision du 02/12/2026 : aucune organisation codée en dur).
        $hasData = collect(self::TABLES)->contains(fn (string $t) => Schema::hasTable($t) && DB::table($t)->exists());

        $companyId = DB::table('compagnies')->where('code', 'DCK')->value('id')
            ?? ($hasData ? DB::table('compagnies')->insertGetId([
                'name' => 'DC-KNOWING',
                'slug' => 'dc-knowing',
                'code' => 'DCK',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]) : null);

        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            // Colonne ajoutée si absente ; le rattachement des lignes existantes est fait dans tous les cas.
            if (! Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('company_id')->nullable()->constrained('compagnies')->restrictOnDelete();
                });
            }

            $query = DB::table($tableName)->whereNull('company_id');

            if ($tableName === 'users') {
                // Les Super Administrateurs deviennent des comptes globaux, sans compagnie (M1).
                $superAdmins = DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('roles.name', 'super_admin')
                    ->pluck('model_has_roles.model_id');
                $query->whereNotIn('id', $superAdmins);
            }

            if ($companyId !== null) {
                $query->update(['company_id' => $companyId]);
            }
        }

        foreach (self::UNIQUES as $tableName => $column) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($column) {
                $table->dropUnique([$column]);
                $table->unique(['company_id', $column]);
            });
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUES as $tableName => $column) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($column) {
                $table->dropUnique(['company_id', $column]);
                $table->unique([$column]);
            });
        }

        foreach (self::TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('company_id');
                });
            }
        }

        Schema::table('compagnies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'rccm', 'dfe', 'address', 'phone', 'email', 'is_active']);
        });
    }
};
