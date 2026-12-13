<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 8 — objectifs de lecture et leur historique par période.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('objectifs_lecture', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('periode', 12);
            $table->unsignedInteger('valeur_cible');
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->boolean('actif')->default(true);
            $table->boolean('rappel_actif')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'actif']);
        });

        // Un seul objectif actif par type et par période : colonne générée
        // NULL quand l'objectif est en pause, donc ignorée par l'index unique.
        DB::statement('ALTER TABLE objectifs_lecture ADD COLUMN actif_cle TINYINT AS (CASE WHEN actif = 1 THEN 1 END) STORED');
        DB::statement('CREATE UNIQUE INDEX objectifs_un_actif_par_type ON objectifs_lecture (user_id, type, periode, actif_cle)');

        Schema::create('progressions_objectif', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('objectif_lecture_id')->constrained('objectifs_lecture')->cascadeOnDelete();
            $table->date('debut_periode');
            $table->date('fin_periode');
            $table->unsignedInteger('valeur_atteinte')->default(0);
            // Cible en vigueur pendant la période : l'historique reste juste si l'objectif change.
            $table->unsignedInteger('valeur_cible');
            $table->dateTime('atteint_le')->nullable();
            $table->dateTime('calcule_le');
            $table->timestamps();

            $table->unique(['objectif_lecture_id', 'debut_periode']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE objectifs_lecture ADD CONSTRAINT objectifs_type_check CHECK (type IN ('livres', 'pages', 'minutes', 'mots', 'seances'))");
            DB::statement("ALTER TABLE objectifs_lecture ADD CONSTRAINT objectifs_periode_check CHECK (periode IN ('jour', 'semaine', 'mois', 'annee'))");
            DB::statement('ALTER TABLE objectifs_lecture ADD CONSTRAINT objectifs_cible_check CHECK (valeur_cible BETWEEN 1 AND 100000)');
            DB::statement('ALTER TABLE objectifs_lecture ADD CONSTRAINT objectifs_dates_check CHECK (date_fin IS NULL OR date_fin >= date_debut)');
            DB::statement('ALTER TABLE progressions_objectif ADD CONSTRAINT progressions_periode_check CHECK (fin_periode >= debut_periode)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('progressions_objectif');
        Schema::dropIfExists('objectifs_lecture');
    }
};
