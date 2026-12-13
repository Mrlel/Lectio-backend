<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catalogue global (livres, auteurs, genres, catégories), partagé sans
 * duplication entre les bibliothèques, et bibliothèque personnelle
 * (livres_bibliotheque), propre à chaque utilisateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'genres'] as $referentiel) {
            Schema::create($referentiel, function (Blueprint $table) {
                $table->smallIncrements('id');
                $table->string('nom', 80);
                $table->string('slug', 90)->unique();
                $table->string('description')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedSmallInteger('ordre')->default(0);
                $table->timestamps();
            });
        }

        Schema::create('auteurs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Collation insensible à la casse et aux accents : « victor hugo » = « Victor Hugo ».
            $table->string('nom_complet', 150)->unique();
            $table->string('nom_tri', 150)->index();
            $table->text('biographie')->nullable();
            $table->foreignUuid('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->fullText('nom_complet');
        });

        Schema::create('livres', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('titre');
            $table->string('sous_titre')->nullable();
            $table->text('description')->nullable();
            $table->char('isbn_13', 13)->nullable()->unique();
            $table->char('isbn_10', 10)->nullable()->index();
            $table->string('editeur', 150)->nullable();
            $table->smallInteger('annee_publication')->nullable();
            $table->string('langue', 5)->nullable();
            $table->unsignedSmallInteger('nombre_pages')->nullable();
            $table->unsignedSmallInteger('categorie_id')->nullable();
            $table->string('couverture_chemin')->nullable();
            $table->foreignUuid('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('categorie_id')->references('id')->on('categories')->nullOnDelete();
            $table->fullText(['titre', 'sous_titre']);
        });

        Schema::create('auteur_livre', function (Blueprint $table) {
            $table->foreignUuid('livre_id')->constrained('livres')->cascadeOnDelete();
            $table->foreignUuid('auteur_id')->constrained('auteurs')->cascadeOnDelete();
            $table->string('role', 15)->default('auteur');
            $table->unsignedTinyInteger('ordre')->default(0);

            $table->primary(['livre_id', 'auteur_id', 'role']);
            $table->index('auteur_id');
        });

        Schema::create('genre_livre', function (Blueprint $table) {
            $table->foreignUuid('livre_id')->constrained('livres')->cascadeOnDelete();
            $table->unsignedSmallInteger('genre_id');

            $table->foreign('genre_id')->references('id')->on('genres')->cascadeOnDelete();
            $table->primary(['livre_id', 'genre_id']);
            $table->index('genre_id');
        });

        Schema::create('livres_bibliotheque', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('livre_id')->constrained('livres')->restrictOnDelete();
            $table->string('statut', 12)->default('a_lire');
            $table->string('format', 10)->default('papier');
            $table->unsignedSmallInteger('page_actuelle')->default(0);
            $table->date('commence_le')->nullable();
            $table->date('termine_le')->nullable();
            $table->unsignedTinyInteger('appreciation')->nullable();
            $table->dateTime('derniere_lecture_le')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'livre_id']);
            // Cible des clés étrangères composites des séances (module Carnets).
            $table->unique(['id', 'user_id']);
            $table->index(['user_id', 'statut']);
            $table->index(['user_id', 'derniere_lecture_le']);
            $table->index(['user_id', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE livres ADD CONSTRAINT livres_nombre_pages_check CHECK (nombre_pages IS NULL OR nombre_pages > 0)');
            DB::statement("ALTER TABLE auteur_livre ADD CONSTRAINT auteur_livre_role_check CHECK (role IN ('auteur', 'traducteur', 'illustrateur', 'prefacier'))");
            DB::statement("ALTER TABLE livres_bibliotheque ADD CONSTRAINT livres_bibliotheque_statut_check CHECK (statut IN ('a_lire', 'en_cours', 'termine', 'abandonne', 'en_pause'))");
            DB::statement("ALTER TABLE livres_bibliotheque ADD CONSTRAINT livres_bibliotheque_format_check CHECK (format IN ('papier', 'numerique', 'audio'))");
            DB::statement('ALTER TABLE livres_bibliotheque ADD CONSTRAINT livres_bibliotheque_appreciation_check CHECK (appreciation IS NULL OR appreciation BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE livres_bibliotheque ADD CONSTRAINT livres_bibliotheque_dates_check CHECK (termine_le IS NULL OR commence_le IS NULL OR termine_le >= commence_le)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('livres_bibliotheque');
        Schema::dropIfExists('genre_livre');
        Schema::dropIfExists('auteur_livre');
        Schema::dropIfExists('livres');
        Schema::dropIfExists('auteurs');
        Schema::dropIfExists('genres');
        Schema::dropIfExists('categories');
    }
};
