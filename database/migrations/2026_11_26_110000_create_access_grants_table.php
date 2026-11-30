<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Droits par périmètre (lot 2.4, CDC section 6, Q-01).
     *
     * Autorisations exceptionnelles par utilisateur et par périmètre
     * (client, dossier, département), accordées par le Super Administrateur
     * via la permission access-grants.manage.
     *
     * Le périmètre est polymorphique : un grant peut viser un client,
     * un dossier ou un département.
     */
    public function up(): void
    {
        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('grantable_type'); // client, folder, department
            $table->unsignedBigInteger('grantable_id');
            $table->string('permission'); // ex: documents.download, clients.view
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'grantable_type', 'grantable_id', 'permission']);
            $table->index(['grantable_type', 'grantable_id']);
            $table->index(['user_id', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_grants');
    }
};
