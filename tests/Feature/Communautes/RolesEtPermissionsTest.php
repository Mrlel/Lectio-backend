<?php

use App\Enums\RoleCommunaute;
use App\Models\JournalActivite;
use App\Models\MembreCommunaute;
use App\Models\User;

function roleDe(MembreCommunaute $membre): string
{
    return MembreCommunaute::sansCloisonnement()->with('role')->findOrFail($membre->id)->roleCommunaute()->value;
}

describe('Attribution des rôles', function () {
    it('permet à un administrateur de nommer un modérateur', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);
        $membre = ajouterMembre($communaute);

        $this->actingAs($admin->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}/members/{$membre->id}"), ['role' => 'moderateur'])
            ->assertOk()->assertJsonPath('data.role.code', 'moderateur');

        expect(roleDe($membre))->toBe('moderateur')
            ->and(JournalActivite::query()->where('action', 'membre.role_modifie')->where('cible_id', $membre->id)->exists())->toBeTrue();
    });

    it('interdit d’attribuer un rôle égal ou supérieur au sien', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);
        $membre = ajouterMembre($communaute);

        $this->actingAs($admin->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}/members/{$membre->id}"), ['role' => 'administrateur'])
            ->assertForbidden();

        expect(roleDe($membre))->toBe('membre');
    });

    it('n’accepte jamais le rôle propriétaire par cette voie', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $membre = ajouterMembre($communaute);

        $this->actingAs($proprietaire)
            ->patchJson(api("communities/{$communaute->slug}/members/{$membre->id}"), ['role' => 'proprietaire'])
            ->assertUnprocessable();
    });

    it('interdit d’agir sur un membre de rang égal ou supérieur', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);
        $autreAdmin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}/members/{$autreAdmin->id}"), ['role' => 'membre'])
            ->assertForbidden();
        $this->actingAs($admin->utilisateur)
            ->deleteJson(api("communities/{$communaute->slug}/members/{$autreAdmin->id}"))
            ->assertForbidden();
    });

    it('interdit d’agir sur soi-même', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}/members/{$admin->id}"), ['role' => 'membre'])
            ->assertForbidden();
    });

    it('refuse toute gestion des rôles à un simple membre', function () {
        $communaute = creerCommunaute();
        $membre = ajouterMembre($communaute);
        $autre = ajouterMembre($communaute);

        $this->actingAs($membre->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}/members/{$autre->id}"), ['role' => 'moderateur'])
            ->assertForbidden();
    });
});

describe('Exclusion', function () {
    it('permet au propriétaire d’exclure un administrateur, qui perd aussitôt l’accès', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))->assertOk();

        $this->actingAs($proprietaire)
            ->deleteJson(api("communities/{$communaute->slug}/members/{$admin->id}"), ['motif' => 'Comportement'])
            ->assertNoContent();

        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))->assertNotFound();
        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}"))->assertOk()
            ->assertJsonMissingPath('data.mon_role');
        expect($communaute->refresh()->nombre_membres)->toBe(1);
    });

    it('refuse l’exclusion à un modérateur (permission non accordée par défaut)', function () {
        $communaute = creerCommunaute();
        $moderateur = ajouterMembre($communaute, role: RoleCommunaute::Moderateur);
        $membre = ajouterMembre($communaute);

        $this->actingAs($moderateur->utilisateur)
            ->deleteJson(api("communities/{$communaute->slug}/members/{$membre->id}"))
            ->assertForbidden();
    });
});

describe('Permissions configurables', function () {
    it('réserve la configuration des permissions au propriétaire', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}/permissions"))->assertForbidden();
    });

    it('accorde une permission supplémentaire aux modérateurs de la seule communauté concernée', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $moderateur = ajouterMembre($communaute, role: RoleCommunaute::Moderateur);
        $membre = ajouterMembre($communaute);

        $autreCommunaute = creerCommunaute();
        $moderateurAilleurs = ajouterMembre($autreCommunaute, role: RoleCommunaute::Moderateur);
        $membreAilleurs = ajouterMembre($autreCommunaute);

        $this->actingAs($proprietaire)->putJson(api("communities/{$communaute->slug}/permissions"), [
            'permissions' => ['moderateur' => ['membres.exclure' => true]],
        ])->assertOk();
        expect($this->actingAs($proprietaire)->getJson(api("communities/{$communaute->slug}/permissions"))
            ->json('data.matrice')['moderateur']['membres.exclure'])->toBeTrue();

        $this->actingAs($moderateur->utilisateur)
            ->deleteJson(api("communities/{$communaute->slug}/members/{$membre->id}"))
            ->assertNoContent();

        $this->actingAs($moderateurAilleurs->utilisateur)
            ->deleteJson(api("communities/{$autreCommunaute->slug}/members/{$membreAilleurs->id}"))
            ->assertForbidden();
    });

    it('retire une permission par défaut', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($proprietaire)->putJson(api("communities/{$communaute->slug}/permissions"), [
            'permissions' => ['administrateur' => ['communaute.modifier' => false]],
        ])->assertOk();

        $this->actingAs($admin->utilisateur)
            ->patchJson(api("communities/{$communaute->slug}"), ['nom' => 'Nouveau nom'])
            ->assertForbidden();
    });

    it('rejette les rôles et permissions inconnus', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);

        $this->actingAs($proprietaire)->putJson(api("communities/{$communaute->slug}/permissions"), [
            'permissions' => ['proprietaire' => ['communaute.modifier' => false], 'membre' => ['inventee' => true]],
        ])->assertUnprocessable();
    });
});
