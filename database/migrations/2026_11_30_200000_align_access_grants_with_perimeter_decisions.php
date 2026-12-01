<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Droits par périmètre (lot 2.4, décisions P1 à P5 du 27/11/2026) : un accès = compte +
     * périmètre (client, département ou dossier) + mode « consultation » ou « consultation et
     * dépôt », avec une date de fin facultative. Les actions restent celles du rôle.
     */
    public function up(): void
    {
        Schema::table('access_grants', function (Blueprint $table) {
            $table->string('mode', 20)->default('consultation')->after('permission');
            $table->date('ends_on')->nullable()->after('mode');
        });

        // Types courts (client, department, folder) au lieu des noms de classes.
        foreach (['client' => 'App\\Models\\Client', 'department' => 'App\\Models\\Department', 'folder' => 'App\\Models\\Folder'] as $short => $class) {
            DB::table('access_grants')->where('grantable_type', $class)->update(['grantable_type' => $short]);
        }
    }

    public function down(): void
    {
        Schema::table('access_grants', function (Blueprint $table) {
            $table->dropColumn(['mode', 'ends_on']);
        });
    }
};
