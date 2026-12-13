<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vocabulaire personnel : mots, rattachement aux séances, historique des
 * révisions (répétition espacée).
 *
 * Le pivot `mots_seance` porte `user_id` et deux clés composites : un mot et
 * une séance de deux comptes différents ne peuvent pas être reliés. Le livre
 * d'origine est facultatif (`ON DELETE SET NULL`), son appartenance à la
 * bibliothèque est vérifiée à la validation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mots_vocabulaire', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('mot', 100);
            $table->string('mot_normalise', 100);
            $table->text('definition');
            $table->string('nature_grammaticale', 20);
            $table->text('exemple')->nullable();
            $table->json('synonymes')->nullable();
            $table->json('antonymes')->nullable();
            $table->foreignUuid('livre_id')->nullable()->constrained('livres')->nullOnDelete();
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('statut', 20)->default('nouveau');
            $table->unsignedTinyInteger('niveau_maitrise')->default(0);
            $table->decimal('facteur_facilite', 3, 2)->default(2.50);
            $table->unsignedSmallInteger('intervalle_jours')->default(0);
            $table->dateTime('prochaine_revision_le')->nullable();
            $table->unsignedSmallInteger('nombre_revisions')->default(0);
            $table->dateTime('maitrise_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'user_id']);
            $table->index(['user_id', 'statut']);
            $table->index(['user_id', 'prochaine_revision_le']);
            $table->index(['user_id', 'mot_normalise']);
        });

        Schema::create('mots_seance', function (Blueprint $table) {
            $table->uuid('mot_vocabulaire_id');
            $table->uuid('seance_lecture_id');
            $table->uuid('user_id');
            $table->timestamp('created_at')->nullable();

            $table->primary(['mot_vocabulaire_id', 'seance_lecture_id']);
            $table->index(['seance_lecture_id', 'user_id']);
            $table->foreign(['mot_vocabulaire_id', 'user_id'], 'mots_seance_mot_fk')
                ->references(['id', 'user_id'])->on('mots_vocabulaire')->cascadeOnDelete();
            $table->foreign(['seance_lecture_id', 'user_id'], 'mots_seance_seance_fk')
                ->references(['id', 'user_id'])->on('seances_lecture')->cascadeOnDelete();
        });

        Schema::create('revisions_vocabulaire', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('mot_vocabulaire_id');
            $table->string('type_exercice', 25);
            $table->unsignedTinyInteger('qualite');
            $table->boolean('reussie');
            $table->unsignedTinyInteger('niveau_avant');
            $table->unsignedTinyInteger('niveau_apres');
            $table->dateTime('revisee_le');

            $table->index(['user_id', 'revisee_le']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign(['mot_vocabulaire_id', 'user_id'], 'revisions_mot_fk')
                ->references(['id', 'user_id'])->on('mots_vocabulaire')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('mots_vocabulaire', fn (Blueprint $table) => $table->fullText(['mot', 'definition']));

            DB::statement("ALTER TABLE mots_vocabulaire ADD CONSTRAINT mots_vocabulaire_nature_check CHECK (nature_grammaticale IN ('nom', 'verbe', 'adjectif', 'adverbe', 'pronom', 'preposition', 'conjonction', 'interjection', 'determinant', 'locution', 'autre'))");
            DB::statement("ALTER TABLE mots_vocabulaire ADD CONSTRAINT mots_vocabulaire_statut_check CHECK (statut IN ('nouveau', 'en_apprentissage', 'maitrise'))");
            DB::statement('ALTER TABLE mots_vocabulaire ADD CONSTRAINT mots_vocabulaire_niveau_check CHECK (niveau_maitrise BETWEEN 0 AND 5)');
            DB::statement('ALTER TABLE mots_vocabulaire ADD CONSTRAINT mots_vocabulaire_facteur_check CHECK (facteur_facilite BETWEEN 1.30 AND 3.00)');
            DB::statement('ALTER TABLE mots_vocabulaire ADD CONSTRAINT mots_vocabulaire_definition_check CHECK (CHAR_LENGTH(definition) BETWEEN 1 AND 2000)');
            DB::statement("ALTER TABLE revisions_vocabulaire ADD CONSTRAINT revisions_type_check CHECK (type_exercice IN ('carte_memoire', 'qcm_definition', 'qcm_mot', 'saisie_mot', 'phrase_a_completer'))");
            DB::statement('ALTER TABLE revisions_vocabulaire ADD CONSTRAINT revisions_qualite_check CHECK (qualite BETWEEN 0 AND 5 AND niveau_avant BETWEEN 0 AND 5 AND niveau_apres BETWEEN 0 AND 5)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions_vocabulaire');
        Schema::dropIfExists('mots_seance');
        Schema::dropIfExists('mots_vocabulaire');
    }
};
