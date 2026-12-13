<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 — adhésion aux communautés : invitations par lien ou code,
 * demandes d'adhésion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations_communaute', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('communaute_id')->constrained('communautes')->cascadeOnDelete();
            $table->foreignUuid('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            // Le code n'est jamais stocké en clair : empreinte SHA-256 et 4 derniers caractères.
            $table->char('code_hache', 64)->unique();
            $table->char('code_fin', 4);
            $table->string('libelle', 80)->nullable();
            $table->unsignedSmallInteger('utilisations_max')->nullable();
            $table->unsignedInteger('nombre_utilisations')->default(0);
            $table->dateTime('expire_le')->nullable();
            $table->dateTime('revoquee_le')->nullable();
            $table->foreignUuid('revoquee_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['communaute_id', 'created_at']);
        });

        Schema::create('demandes_adhesion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('communaute_id')->constrained('communautes')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->string('statut', 12)->default('en_attente');
            $table->foreignUuid('traitee_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('traitee_le')->nullable();
            $table->string('motif_refus', 300)->nullable();
            $table->timestamps();

            $table->index(['communaute_id', 'statut', 'created_at']);
            $table->index(['user_id', 'statut']);
        });

        // Une seule demande en attente par personne et par communauté :
        // colonne générée NULL hors attente, donc ignorée par l'index unique.
        DB::statement("ALTER TABLE demandes_adhesion ADD COLUMN en_attente TINYINT AS (CASE WHEN statut = 'en_attente' THEN 1 END) STORED");
        DB::statement('CREATE UNIQUE INDEX demandes_adhesion_une_en_attente ON demandes_adhesion (communaute_id, user_id, en_attente)');

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE demandes_adhesion ADD CONSTRAINT demandes_statut_check CHECK (statut IN ('en_attente', 'acceptee', 'refusee', 'annulee'))");
            DB::statement('ALTER TABLE demandes_adhesion ADD CONSTRAINT demandes_message_check CHECK (message IS NULL OR CHAR_LENGTH(message) <= 500)');
            DB::statement('ALTER TABLE invitations_communaute ADD CONSTRAINT invitations_utilisations_check CHECK (utilisations_max IS NULL OR utilisations_max BETWEEN 1 AND 1000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_adhesion');
        Schema::dropIfExists('invitations_communaute');
    }
};
