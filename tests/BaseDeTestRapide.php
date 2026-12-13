<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Variante de RefreshDatabase adaptée à MySQL sous Windows, où les opérations
 * de schéma sont lentes : la base `lectio_test` n'est recréée (migrate:fresh
 * + référentiels) que si ses migrations diffèrent de celles du projet.
 * Chaque test s'exécute ensuite dans une transaction annulée à la fin.
 */
trait BaseDeTestRapide
{
    use RefreshDatabase {
        refreshTestDatabase as protected rafraichirBaseDeTest;
    }

    protected function refreshTestDatabase(): void
    {
        if (! RefreshDatabaseState::$migrated && $this->baseDeTestAJour()) {
            RefreshDatabaseState::$migrated = true;
        }

        $this->rafraichirBaseDeTest();
    }

    private function baseDeTestAJour(): bool
    {
        if (! Schema::hasTable('migrations') || ! Schema::hasTable('roles')) {
            return false;
        }

        $fichiers = collect(glob(database_path('migrations/*.php')) ?: [])
            ->map(fn (string $chemin) => basename($chemin, '.php'))
            ->sort()->values()->all();

        $executees = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();

        return $fichiers === $executees && DB::table('roles')->count() > 0;
    }
}
