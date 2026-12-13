<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fichier PDF du livre, propre à l'entrée de bibliothèque (l'exemplaire
 * numérique du lecteur, jamais partagé), et position de lecture dans ce
 * fichier (distincte de la page du livre papier).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('livres_bibliotheque', function (Blueprint $table) {
            $table->string('fichier_chemin')->nullable()->after('derniere_lecture_le');
            $table->string('fichier_nom', 255)->nullable()->after('fichier_chemin');
            $table->unsignedInteger('fichier_taille')->nullable()->after('fichier_nom');
            $table->dateTime('fichier_ajoute_le')->nullable()->after('fichier_taille');
            $table->unsignedInteger('fichier_page')->nullable()->after('fichier_ajoute_le');
        });
    }

    public function down(): void
    {
        Schema::table('livres_bibliotheque', function (Blueprint $table) {
            $table->dropColumn(['fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_ajoute_le', 'fichier_page']);
        });
    }
};
