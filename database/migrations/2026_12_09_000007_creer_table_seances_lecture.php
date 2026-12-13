<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Séances de lecture. Les clés étrangères composites (…, user_id) rendent
 * impossible, au niveau de la base, le rattachement d'une séance au carnet
 * ou au livre d'un autre utilisateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seances_lecture', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('carnet_lecture_id');
            $table->uuid('livre_bibliotheque_id');
            $table->date('date_lecture');
            $table->time('heure_debut')->nullable();
            $table->time('heure_fin')->nullable();
            $table->unsignedSmallInteger('page_debut')->nullable();
            $table->unsignedSmallInteger('page_fin')->nullable();
            $table->unsignedSmallInteger('pages_lues');
            $table->unsignedSmallInteger('duree_minutes');
            $table->text('resume')->nullable();
            $table->text('ressenti')->nullable();
            $table->text('notes_complementaires')->nullable();
            $table->timestamps();

            $table->foreign(['carnet_lecture_id', 'user_id'], 'seances_carnet_proprietaire_fk')
                ->references(['id', 'user_id'])->on('carnets_lecture')->cascadeOnDelete();
            // Retirer un livre de sa bibliothèque supprime ses séances (l'interface prévient).
            $table->foreign(['livre_bibliotheque_id', 'user_id'], 'seances_livre_proprietaire_fk')
                ->references(['id', 'user_id'])->on('livres_bibliotheque')->cascadeOnDelete();

            // Cible des clés étrangères composites du vocabulaire et des notes.
            $table->unique(['id', 'user_id']);
            $table->index(['user_id', 'date_lecture']);
            $table->index(['carnet_lecture_id', 'date_lecture']);
            $table->index(['livre_bibliotheque_id', 'date_lecture']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE seances_lecture ADD CONSTRAINT seances_pages_check CHECK (page_fin IS NULL OR page_debut IS NULL OR page_fin >= page_debut)');
            DB::statement('ALTER TABLE seances_lecture ADD CONSTRAINT seances_duree_check CHECK (duree_minutes BETWEEN 1 AND 1440)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seances_lecture');
    }
};
