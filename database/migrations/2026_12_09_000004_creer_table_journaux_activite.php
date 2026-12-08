<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des actions sensibles. Ne contient jamais de mot de passe, de jeton
 * ni de contenu personnel (notes, carnets) : uniquement l'action, l'acteur,
 * la cible et des propriétés en liste blanche.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journaux_activite', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->nullOnDelete();
            $table->string('action', 100);
            $table->string('cible_type', 50)->nullable();
            $table->char('cible_id', 36)->nullable();
            $table->json('proprietes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('agent_utilisateur')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['communaute_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journaux_activite');
    }
};
