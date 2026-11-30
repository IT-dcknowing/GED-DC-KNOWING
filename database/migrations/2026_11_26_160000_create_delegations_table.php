<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');           // Collaborateur délégant
            $table->unsignedBigInteger('delegate_id');       // Stagiaire délégataire
            $table->string('operation');                     // Ex: "classify_document_on_doc_5"
            $table->unsignedBigInteger('document_id')->nullable(); // Document concerné (si applicable)
            $table->date('expires_at')->nullable();          // Date d'expiration
            $table->enum('status', ['pending', 'accepted', 'executed', 'cancelled']);
            $table->timestamps();

            $table->index('user_id');
            $table->index('delegate_id');
            $table->index('status');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delegations');
    }
};