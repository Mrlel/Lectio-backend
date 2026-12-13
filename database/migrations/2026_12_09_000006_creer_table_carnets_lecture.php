<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carnets de lecture : personnels, éventuellement partagés (en lecture) avec
 * une communauté dont l'auteur est membre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carnets_lecture', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // RESTRICT (et non SET NULL) : MySQL interdit une contrainte CHECK sur une colonne
            // dont la clé étrangère a une action référentielle. Les communautés ne sont
            // supprimées que logiquement ; une purge définitive rend d'abord les carnets privés.
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->restrictOnDelete();
            $table->string('titre', 150);
            $table->text('description')->nullable();
            $table->char('couleur', 7)->nullable();
            $table->string('visibilite', 12)->default('prive');
            $table->dateTime('archive_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Cible des clés étrangères composites des séances (module 3).
            $table->unique(['id', 'user_id']);
            $table->index(['user_id', 'archive_le']);
            $table->index(['communaute_id', 'visibilite']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE carnets_lecture ADD CONSTRAINT carnets_lecture_visibilite_check CHECK (visibilite IN ('prive', 'communaute'))");
            DB::statement("ALTER TABLE carnets_lecture ADD CONSTRAINT carnets_lecture_partage_check CHECK ((visibilite = 'communaute') = (communaute_id IS NOT NULL))");
            DB::statement("ALTER TABLE carnets_lecture ADD CONSTRAINT carnets_lecture_couleur_check CHECK (couleur IS NULL OR couleur REGEXP '^#[0-9A-Fa-f]{6}$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carnets_lecture');
    }
};
