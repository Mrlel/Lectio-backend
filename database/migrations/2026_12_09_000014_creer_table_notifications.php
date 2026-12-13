<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 9 — notifications internes (table native Laravel, canal « database »)
 * et invitations adressées à un lecteur précis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 40);
            $table->uuidMorphs('notifiable');
            // JSON (et non TEXT) : on y cherche `communaute_id` et la clé de regroupement.
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_id', 'read_at', 'updated_at']);
        });

        Schema::table('invitations_communaute', function (Blueprint $table) {
            $table->foreignUuid('destinataire_id')->nullable()->after('cree_par_id')
                ->constrained('users')->cascadeOnDelete();
            $table->index(['destinataire_id', 'revoquee_le']);
        });
    }

    public function down(): void
    {
        Schema::table('invitations_communaute', function (Blueprint $table) {
            $table->dropConstrainedForeignId('destinataire_id');
        });
        Schema::dropIfExists('notifications');
    }
};
