<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du tenant : la communauté, ses paramètres, ses membres et les
 * surcharges de permissions propres à chaque communauté.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communautes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nom', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('logo_chemin')->nullable();
            $table->string('visibilite', 10);
            $table->string('statut', 12)->default('active');
            $table->foreignUuid('proprietaire_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('nombre_membres')->default(0);
            $table->timestamp('fermee_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['visibilite', 'statut']);
            $table->fullText(['nom', 'description']);
        });

        Schema::create('parametres_communaute', function (Blueprint $table) {
            $table->foreignUuid('communaute_id')->primary()->constrained('communautes')->cascadeOnDelete();
            $table->string('mode_adhesion', 20)->default('sur_demande');
            $table->boolean('membres_peuvent_inviter')->default(false);
            $table->boolean('moderation_prealable')->default(false);
            $table->text('regles')->nullable();
            $table->string('langue', 5)->default('fr');
            $table->json('options')->nullable();
            $table->timestamps();
        });

        Schema::create('membres_communaute', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('communaute_id')->constrained('communautes')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('role_id');
            $table->string('statut', 10)->default('actif');
            $table->timestamp('rejoint_le');
            $table->foreignUuid('invite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('exclu_le')->nullable();
            $table->foreignUuid('exclu_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motif_exclusion')->nullable();
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
            $table->unique(['communaute_id', 'user_id']);
            $table->index(['user_id', 'statut']);
            $table->index(['communaute_id', 'role_id']);
        });

        Schema::create('permissions_communaute', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('communaute_id')->constrained('communautes')->cascadeOnDelete();
            $table->unsignedSmallInteger('role_id');
            $table->unsignedSmallInteger('permission_id');
            $table->boolean('accordee');
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $table->unique(['communaute_id', 'role_id', 'permission_id'], 'permissions_communaute_unique');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE communautes ADD CONSTRAINT communautes_visibilite_check CHECK (visibilite IN ('publique', 'privee'))");
            DB::statement("ALTER TABLE communautes ADD CONSTRAINT communautes_statut_check CHECK (statut IN ('active', 'fermee', 'suspendue'))");
            DB::statement("ALTER TABLE parametres_communaute ADD CONSTRAINT parametres_communaute_mode_check CHECK (mode_adhesion IN ('sur_demande', 'sur_invitation'))");
            DB::statement("ALTER TABLE membres_communaute ADD CONSTRAINT membres_communaute_statut_check CHECK (statut IN ('actif', 'exclu'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions_communaute');
        Schema::dropIfExists('membres_communaute');
        Schema::dropIfExists('parametres_communaute');
        Schema::dropIfExists('communautes');
    }
};
