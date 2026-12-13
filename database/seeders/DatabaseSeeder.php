<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Données initiales de production : uniquement les référentiels.
 * Aucune donnée fictive n'est insérée.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferentielSeeder::class);
    }
}
