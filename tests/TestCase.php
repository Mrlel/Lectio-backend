<?php

namespace Tests;

use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Les référentiels (rôles, permissions) sont nécessaires à chaque test. */
    protected bool $seed = true;

    protected string $seeder = ReferentielSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Les requêtes de test se présentent comme la SPA (domaine « stateful » de
        // Sanctum) : session et protection CSRF s'appliquent comme en production.
        $this->withHeader('Referer', rtrim((string) config('app.frontend_url'), '/').'/');
    }
}
