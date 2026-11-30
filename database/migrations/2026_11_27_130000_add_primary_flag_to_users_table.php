<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Étape B, décision M4 : un seul Super Administrateur principal, global et protégé.
     *
     * Le plus ancien Super Administrateur actif devient le compte principal.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_primary')->default(false);
        });

        $primary = DB::table('users')
            ->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'super_admin')
            ->where('users.is_active', true)
            ->whereNull('users.company_id')
            ->orderBy('users.id')
            ->value('users.id');

        if ($primary !== null) {
            DB::table('users')->where('id', $primary)->update(['is_primary' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_primary');
        });
    }
};
