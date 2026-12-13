<?php

namespace Database\Seeders;

use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Données de référence indispensables au fonctionnement de Lectorum
 * (rôles et permissions communautaires, catégories et genres littéraires). Idempotent : peut être rejoué en
 * production sans dupliquer ni écraser les réglages des communautés.
 */
class ReferentielSeeder extends Seeder
{
    public function run(): void
    {
        $maintenant = now();

        DB::table('roles')->upsert(
            array_map(fn (RoleCommunaute $role) => [
                'code' => $role->value,
                'libelle' => $role->libelle(),
                'niveau' => $role->niveau(),
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ], RoleCommunaute::cases()),
            ['code'],
            ['libelle', 'niveau', 'updated_at'],
        );

        DB::table('permissions')->upsert(
            array_map(fn (PermissionCommunaute $permission) => [
                'code' => $permission->value,
                'libelle' => $permission->libelle(),
                'groupe' => $permission->groupe(),
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ], PermissionCommunaute::cases()),
            ['code'],
            ['libelle', 'groupe', 'updated_at'],
        );

        $roles = DB::table('roles')->pluck('id', 'code');
        $permissions = DB::table('permissions')->pluck('id', 'code');

        // Les permissions par défaut ne sont insérées que si elles n'existent pas :
        // un super administrateur peut les avoir ajustées depuis l'administration.
        foreach (PermissionCommunaute::cases() as $permission) {
            foreach ($permission->rolesParDefaut() as $role) {
                DB::table('permission_role')->insertOrIgnore([
                    'permission_id' => $permissions[$permission->value],
                    'role_id' => $roles[$role->value],
                ]);
            }
        }

        Role::viderCache();

        $this->referentielLitteraire('categories', self::CATEGORIES);
        $this->referentielLitteraire('genres', self::GENRES);
    }

    /** Grandes catégories : forme de l'ouvrage. */
    private const CATEGORIES = [
        'Roman', 'Nouvelles', 'Poésie', 'Théâtre', 'Essai', 'Biographie et mémoires',
        'Bande dessinée', 'Conte et littérature orale', 'Jeunesse', 'Document et témoignage',
        'Ouvrage pratique', 'Manuel et savoir',
    ];

    /** Genres : thème ou registre, combinables entre eux. */
    private const GENRES = [
        'Classique', 'Littérature africaine', 'Littérature contemporaine', 'Roman historique',
        'Policier et thriller', 'Science-fiction', 'Fantasy', 'Fantastique et horreur',
        'Romance', 'Aventure', 'Roman épistolaire', 'Autobiographie', 'Philosophie',
        'Spiritualité et religion', 'Histoire', 'Politique et société', 'Économie',
        'Sciences', 'Psychologie', 'Développement personnel', 'Art et culture', 'Voyage',
        'Humour', 'Satire',
    ];

    /**
     * Insère les entrées manquantes sans toucher à celles qui existent : le super
     * administrateur peut les avoir renommées, réordonnées ou désactivées.
     *
     * @param  list<string>  $noms
     */
    private function referentielLitteraire(string $table, array $noms): void
    {
        $maintenant = now();

        foreach ($noms as $position => $nom) {
            DB::table($table)->insertOrIgnore([
                'nom' => $nom,
                'slug' => Str::slug($nom),
                'ordre' => ($position + 1) * 10,
                'active' => true,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }
    }
}
