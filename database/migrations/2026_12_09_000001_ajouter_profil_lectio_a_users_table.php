<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colonnes propres à Lectorum sur la table native `users`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 100)->change();
            $table->string('email', 191)->change();
            $table->string('pseudo', 40)->unique()->after('name');
            $table->string('avatar_chemin')->nullable()->after('remember_token');
            $table->string('biographie', 500)->nullable()->after('avatar_chemin');
            $table->string('langue', 5)->default('fr')->after('biographie');
            $table->string('fuseau_horaire', 64)->default('Africa/Abidjan')->after('langue');
            $table->string('role_plateforme', 20)->default('utilisateur')->after('fuseau_horaire');
            $table->timestamp('suspendu_le')->nullable()->index()->after('role_plateforme');
            $table->string('motif_suspension')->nullable()->after('suspendu_le');
            $table->timestamp('derniere_connexion_le')->nullable()->after('motif_suspension');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_plateforme_check CHECK (role_plateforme IN ('utilisateur', 'super_admin'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users DROP CHECK users_role_plateforme_check');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['pseudo']);
            $table->dropIndex(['suspendu_le']);
            $table->dropColumn([
                'pseudo', 'avatar_chemin', 'biographie', 'langue', 'fuseau_horaire',
                'role_plateforme', 'suspendu_le', 'motif_suspension', 'derniere_connexion_le',
            ]);
        });
    }
};
