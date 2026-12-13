<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes de lecture, citations et catégories personnelles de notes.
 *
 * Séance et catégorie sont rattachées par des clés étrangères simples
 * `ON DELETE SET NULL` (supprimer une séance ou une catégorie conserve la
 * note) ; leur appartenance à l'auteur est vérifiée à la validation. Une clé
 * composite (…, user_id) ne pourrait pas remettre à NULL la seule colonne
 * facultative. `communaute_id` : RESTRICT, comme pour les carnets (contrainte
 * CHECK sur la colonne, cf. migration 000006).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nom', 60);
            $table->char('couleur', 7)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'nom']);
            $table->unique(['id', 'user_id']);
        });

        Schema::create('notes_lecture', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('livre_id')->constrained('livres')->restrictOnDelete();
            $table->foreignUuid('seance_lecture_id')->nullable()->constrained('seances_lecture')->nullOnDelete();
            $table->foreignUuid('categorie_note_id')->nullable()->constrained('categories_notes')->nullOnDelete();
            $table->string('type', 20);
            $table->string('titre', 150)->nullable();
            $table->text('contenu');
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('visibilite', 12)->default('privee');
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->restrictOnDelete();
            $table->dateTime('partagee_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'livre_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['communaute_id', 'visibilite']);
            $table->index(['visibilite', 'partagee_le']);
        });

        Schema::create('citations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('livre_id')->constrained('livres')->restrictOnDelete();
            $table->foreignUuid('seance_lecture_id')->nullable()->constrained('seances_lecture')->nullOnDelete();
            $table->string('texte', 600);
            $table->string('attribution', 200);
            $table->unsignedSmallInteger('page')->nullable();
            $table->text('commentaire')->nullable();
            $table->string('visibilite', 12)->default('privee');
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->restrictOnDelete();
            $table->dateTime('partagee_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'livre_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['communaute_id', 'visibilite']);
            $table->index(['visibilite', 'partagee_le']);
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('notes_lecture', fn (Blueprint $table) => $table->fullText(['titre', 'contenu']));
            Schema::table('citations', fn (Blueprint $table) => $table->fullText(['texte']));

            DB::statement("ALTER TABLE categories_notes ADD CONSTRAINT categories_notes_couleur_check CHECK (couleur IS NULL OR couleur REGEXP '^#[0-9A-Fa-f]{6}$')");

            foreach (['notes_lecture', 'citations'] as $table) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_visibilite_check CHECK (visibilite IN ('privee', 'communaute', 'publique'))");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_communaute_check CHECK ((visibilite = 'communaute') = (communaute_id IS NOT NULL))");
            }

            DB::statement("ALTER TABLE notes_lecture ADD CONSTRAINT notes_lecture_type_check CHECK (type IN ('idee_principale', 'passage_important', 'reflexion', 'question', 'critique'))");
            DB::statement('ALTER TABLE notes_lecture ADD CONSTRAINT notes_lecture_contenu_check CHECK (CHAR_LENGTH(contenu) BETWEEN 1 AND 20000)');
            DB::statement('ALTER TABLE citations ADD CONSTRAINT citations_texte_check CHECK (CHAR_LENGTH(texte) BETWEEN 1 AND 600)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('citations');
        Schema::dropIfExists('notes_lecture');
        Schema::dropIfExists('categories_notes');
    }
};
