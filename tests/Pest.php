<?php

use App\Actions\Bibliotheque\AjouterLivre;
use App\Actions\Communautes\CreerCommunaute;
use App\Enums\RoleCommunaute;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\LivreBibliotheque;
use App\Models\MembreCommunaute;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\CommunauteCourante;
use Tests\BaseDeTestRapide;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(BaseDeTestRapide::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Fonctions utilitaires des tests
|--------------------------------------------------------------------------
*/

/**
 * Crée une communauté par l'action métier réelle (adhésion du propriétaire incluse).
 *
 * @param  array<string, string|null>  $donnees
 */
function creerCommunaute(?User $proprietaire = null, array $donnees = []): Communaute
{
    Role::viderCache();
    // Hors requête : aucune communauté active (le contexte d'une requête de test précédente ne déborde pas).
    app(CommunauteCourante::class)->oublier();

    return app(CreerCommunaute::class)->executer($proprietaire ?? User::factory()->create(), array_merge([
        'nom' => 'Communauté '.fake()->unique()->word(),
        'description' => 'Une communauté de test.',
        'visibilite' => 'publique',
    ], $donnees));
}

/** Ajoute un membre actif avec le rôle donné. */
function ajouterMembre(Communaute $communaute, ?User $utilisateur = null, RoleCommunaute $role = RoleCommunaute::Membre): MembreCommunaute
{
    $membre = new MembreCommunaute;
    $membre->forceFill([
        'communaute_id' => $communaute->id,
        'user_id' => ($utilisateur ?? User::factory()->create())->id,
        'role_id' => Role::idPour($role),
        'statut' => StatutMembre::Actif,
        'rejoint_le' => now(),
    ])->save();

    $communaute->increment('nombre_membres');

    return $membre->load('role', 'utilisateur');
}

/**
 * Ajoute un livre à la bibliothèque d'un utilisateur par l'action métier réelle.
 *
 * @param  array<string, mixed>  $fiche
 * @param  array<string, mixed>  $suivi
 */
function ajouterLivre(User $utilisateur, array $fiche = [], array $suivi = []): LivreBibliotheque
{
    return app(AjouterLivre::class)->executer($utilisateur, array_merge([
        'statut' => 'a_lire',
        'format' => 'papier',
        'livre' => array_merge([
            'titre' => 'Livre '.fake()->unique()->word(),
            'auteurs' => [['nom' => 'Mariama Bâ']],
        ], $fiche),
    ], $suivi));
}

/** URL de l'API v1. */
function api(string $chemin): string
{
    return '/api/v1/'.ltrim($chemin, '/');
}
