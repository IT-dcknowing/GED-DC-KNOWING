<?php

use App\Models\Client;
use App\Models\Company;
use App\Models\Exercise;
use App\Models\Scopes\CompanyScope;
use App\Services\Organisation\DocumentReferentialService;
use App\Services\Organisation\FolderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Explorateur documentaire (décisions X1 à X3 du 29/11/2026).
     *
     * - Dossiers : espace (client ou cabinet), code à deux chiffres, clé du modèle, visibilité
     *   « client » (portail à venir), permission des dossiers à accès restreint, ordre d'affichage.
     * - Types documentaires : espace, dossier de rangement (clé du modèle), réservé au cabinet.
     * - Reconstruction : l'arborescence du CDC est remplacée par celle de la maquette. Refusée si
     *   un document existe déjà, pour ne rien perdre.
     */
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->string('space', 10)->default('client')->after('company_id');
            $table->string('code', 4)->nullable()->after('name');
            $table->string('model_key', 60)->nullable()->after('kind');
            $table->boolean('client_visible')->default(false)->after('model_key');
            $table->string('permission', 40)->nullable()->after('client_visible');
            $table->unsignedSmallInteger('position')->default(0)->after('permission');
            $table->index(['company_id', 'space']);
        });

        Schema::table('document_types', function (Blueprint $table) {
            $table->string('space', 10)->default('client')->after('company_id');
            $table->string('target', 60)->nullable()->after('name');
            $table->boolean('cabinet_only')->default(false)->after('target');
            $table->unsignedSmallInteger('position')->default(0)->after('cabinet_only');
        });

        if (Schema::hasTable('documents') && DB::table('documents')->exists()) {
            throw new RuntimeException('Des documents existent : la reconstruction de l\'arborescence doit être faite à la main.');
        }

        DB::transaction(function () {
            DB::table('exercises')->update(['folder_id' => null]);
            // Les enfants d'abord : la clé parent_id est en cascade, mais SQLite et MySQL n'ont pas le même ordre.
            DB::table('folders')->orderByDesc('depth')->get(['id'])->chunk(200)
                ->each(fn ($rows) => DB::table('folders')->whereIn('id', $rows->pluck('id'))->delete());

            DB::table('document_types')->delete();
            DB::table('document_categories')->delete();

            $folders = app(FolderService::class);
            $referential = app(DocumentReferentialService::class);

            foreach (Company::query()->orderBy('id')->get() as $company) {
                $folders->ensureCabinetTree($company->id);
                $referential->seedForCompany($company->id);
            }

            foreach (Client::withoutGlobalScope(CompanyScope::class)->orderBy('id')->get() as $client) {
                $folders->createForClient($client);
            }

            foreach (Exercise::withoutGlobalScope(CompanyScope::class)->with('client')->orderBy('id')->get() as $exercise) {
                $folder = $folders->createExerciseFolder($exercise->client, (int) $exercise->annee, $exercise->created_by);
                $exercise->forceFill(['folder_id' => $folder->id])->save();
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn(['space', 'target', 'cabinet_only', 'position']);
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'space']);
            $table->dropColumn(['space', 'code', 'model_key', 'client_visible', 'permission', 'position']);
        });
    }
};
