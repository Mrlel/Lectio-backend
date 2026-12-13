<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('contenu');
            $table->foreignUuid('livre_id')->nullable()->constrained('livres')->nullOnDelete();
            $table->foreignUuid('note_lecture_id')->nullable()->constrained('notes_lecture')->nullOnDelete();
            $table->foreignUuid('citation_id')->nullable()->constrained('citations')->nullOnDelete();
            $table->unsignedTinyInteger('appreciation')->nullable();
            // Progression partagée : instantané pris par le serveur à la publication.
            $table->unsignedSmallInteger('page_atteinte')->nullable();
            $table->unsignedSmallInteger('pages_livre')->nullable();
            $table->string('statut', 12)->default('publiee');
            $table->boolean('epinglee')->default(false);
            $table->foreignUuid('moderee_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('moderee_le')->nullable();
            $table->string('motif_moderation', 255)->nullable();
            $table->unsignedInteger('nombre_commentaires')->default(0);
            $table->unsignedInteger('nombre_reactions')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'communaute_id']);
            $table->index(['communaute_id', 'statut', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('commentaires', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('publication_id');
            $table->uuid('communaute_id')->nullable();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->text('contenu');
            $table->string('statut', 12)->default('publie');
            $table->foreignUuid('moderee_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('moderee_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('publication_id')->references('id')->on('publications')->cascadeOnDelete();
            // Un commentaire ne peut pas viser la publication d'une autre communauté.
            $table->foreign(['publication_id', 'communaute_id'], 'commentaires_publication_communaute_fk')
                ->references(['id', 'communaute_id'])->on('publications')->cascadeOnDelete();
            $table->foreign('communaute_id')->references('id')->on('communautes')->cascadeOnDelete();
            $table->foreign('parent_id')->references('id')->on('commentaires')->cascadeOnDelete();
            $table->index(['publication_id', 'parent_id', 'created_at']);
        });

        Schema::create('reactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('cible_type', 20);
            $table->uuid('cible_id');
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->cascadeOnDelete();
            $table->string('type', 12);
            $table->timestamps();

            $table->unique(['user_id', 'cible_type', 'cible_id']);
            $table->index(['cible_type', 'cible_id', 'type']);
        });

        Schema::create('favoris', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('publication_id')->constrained('publications')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['user_id', 'publication_id']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('signalements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('signale_par_id')->constrained('users')->cascadeOnDelete();
            $table->string('cible_type', 20);
            $table->uuid('cible_id');
            $table->foreignUuid('communaute_id')->nullable()->constrained('communautes')->cascadeOnDelete();
            $table->string('motif', 20);
            $table->string('details', 1000)->nullable();
            $table->string('statut', 12)->default('en_attente');
            $table->foreignUuid('traite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('traite_le')->nullable();
            $table->string('decision', 255)->nullable();
            $table->boolean('escalade')->default(false);
            $table->timestamps();

            $table->unique(['signale_par_id', 'cible_type', 'cible_id']);
            $table->index(['communaute_id', 'statut', 'created_at']);
            $table->index(['cible_type', 'cible_id', 'statut']);
        });

        DB::statement("ALTER TABLE publications ADD CONSTRAINT publications_type_check CHECK (type IN ('progression','avis','note','citation','recommandation','decouverte','discussion'))");
        DB::statement("ALTER TABLE publications ADD CONSTRAINT publications_statut_check CHECK (statut IN ('en_attente','publiee','masquee'))");
        DB::statement('ALTER TABLE publications ADD CONSTRAINT publications_appreciation_check CHECK (appreciation IS NULL OR appreciation BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE publications ADD CONSTRAINT publications_contenu_check CHECK (CHAR_LENGTH(contenu) BETWEEN 1 AND 10000)');
        DB::statement("ALTER TABLE commentaires ADD CONSTRAINT commentaires_statut_check CHECK (statut IN ('publie','masque'))");
        DB::statement('ALTER TABLE commentaires ADD CONSTRAINT commentaires_contenu_check CHECK (CHAR_LENGTH(contenu) BETWEEN 1 AND 3000)');
        DB::statement("ALTER TABLE reactions ADD CONSTRAINT reactions_cible_check CHECK (cible_type IN ('publication','commentaire'))");
        DB::statement("ALTER TABLE reactions ADD CONSTRAINT reactions_type_check CHECK (type IN ('jaime','inspirant','utile','bravo'))");
        DB::statement("ALTER TABLE signalements ADD CONSTRAINT signalements_cible_check CHECK (cible_type IN ('publication','commentaire'))");
        DB::statement("ALTER TABLE signalements ADD CONSTRAINT signalements_motif_check CHECK (motif IN ('spam','harcelement','inapproprie','droits_auteur','autre'))");
        DB::statement("ALTER TABLE signalements ADD CONSTRAINT signalements_statut_check CHECK (statut IN ('en_attente','traite','rejete'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('signalements');
        Schema::dropIfExists('favoris');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('commentaires');
        Schema::dropIfExists('publications');
    }
};
