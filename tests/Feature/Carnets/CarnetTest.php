<?php

use App\Enums\RoleCommunaute;
use App\Enums\RolePlateforme;
use App\Models\CarnetLecture;
use App\Models\MembreCommunaute;
use App\Models\User;

describe('Mes carnets', function () {
    it('crée un carnet privé par défaut', function () {
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)->postJson(api('notebooks'), [
            'titre' => 'Lectures de l’été',
            'description' => 'Romans africains.',
            'couleur' => '#2C4A3B',
        ])->assertCreated()
            ->assertJsonPath('data.titre', 'Lectures de l’été')
            ->assertJsonPath('data.visibilite', 'prive')
            ->assertJsonPath('data.communaute', null)
            ->assertJsonPath('data.est_auteur', true)
            ->assertJsonMissingPath('data.auteur');

        expect($utilisateur->carnets()->count())->toBe(1);
    });

    it('en tient plusieurs, archive et désarchive', function () {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        $premier = $this->postJson(api('notebooks'), ['titre' => 'Premier'])->json('data.id');
        $this->postJson(api('notebooks'), ['titre' => 'Second'])->assertCreated();

        $this->postJson(api("notebooks/{$premier}/archive"))->assertOk()->assertJsonPath('data.archive_le', fn ($v) => $v !== null);

        $this->getJson(api('notebooks'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Second');
        $this->getJson(api('notebooks?archives=1'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Premier');

        $this->postJson(api("notebooks/{$premier}/unarchive"))->assertOk()->assertJsonPath('data.archive_le', null);
        $this->getJson(api('notebooks'))->assertJsonCount(2, 'data');
    });

    it('modifie puis supprime un carnet', function () {
        $utilisateur = User::factory()->create();
        $id = $this->actingAs($utilisateur)->postJson(api('notebooks'), ['titre' => 'Brouillon'])->json('data.id');

        $this->patchJson(api("notebooks/{$id}"), ['titre' => 'Carnet de lecture', 'couleur' => null])
            ->assertOk()->assertJsonPath('data.titre', 'Carnet de lecture');
        $this->deleteJson(api("notebooks/{$id}"))->assertNoContent();

        $this->getJson(api("notebooks/{$id}"))->assertNotFound();
        expect(CarnetLecture::withTrashed()->count())->toBe(1);
    });

    it('valide les données', function (array $donnees, array $erreurs) {
        $this->actingAs(User::factory()->create())->postJson(api('notebooks'), $donnees)
            ->assertUnprocessable()->assertJsonValidationErrors($erreurs);
    })->with([
        'sans titre' => [[], ['titre']],
        'couleur invalide' => [['titre' => 'X', 'couleur' => 'red'], ['couleur']],
        'titre trop long' => [['titre' => str_repeat('a', 151)], ['titre']],
    ]);

    it('exige une adresse e-mail vérifiée pour écrire', function () {
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson(api('notebooks'), ['titre' => 'X'])->assertForbidden();
    });
});

describe('Partage avec une communauté', function () {
    beforeEach(function () {
        $this->auteur = User::factory()->create();
        $this->communaute = creerCommunaute($this->auteur);
        $this->membre = ajouterMembre($this->communaute)->utilisateur;
    });

    it('partage un carnet avec une communauté dont on est membre', function () {
        $reponse = $this->actingAs($this->auteur)->postJson(api('notebooks'), [
            'titre' => 'Lecture commune', 'communaute_id' => $this->communaute->id,
        ])->assertCreated()
            ->assertJsonPath('data.visibilite', 'communaute')
            ->assertJsonPath('data.communaute.slug', $this->communaute->slug);

        $id = $reponse->json('data.id');

        // Le membre le lit, avec le profil public de l'auteur, mais ne le modifie pas.
        $this->actingAs($this->membre)->getJson(api("notebooks/{$id}"))->assertOk()
            ->assertJsonPath('data.est_auteur', false)
            ->assertJsonPath('data.auteur.pseudo', $this->auteur->pseudo)
            ->assertJsonMissingPath('data.auteur.email');
        $this->actingAs($this->membre)->patchJson(api("notebooks/{$id}"), ['titre' => 'Piraté'])->assertNotFound();
        $this->actingAs($this->membre)->deleteJson(api("notebooks/{$id}"))->assertNotFound();

        $this->actingAs($this->membre)->getJson(api("communities/{$this->communaute->slug}/notebooks"))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Lecture commune');
    });

    it('suit l’état de la communauté : fermée, seul son propriétaire lit encore le carnet', function () {
        $carnet = $this->actingAs($this->membre)->postJson(api('notebooks'), [
            'titre' => 'Partagé', 'communaute_id' => $this->communaute->id,
        ])->json('data.id');
        $lecteur = ajouterMembre($this->communaute)->utilisateur;

        $this->actingAs($this->auteur)->postJson(api("communities/{$this->communaute->slug}/close"))->assertOk();

        $this->actingAs($lecteur)->getJson(api("notebooks/{$carnet}"))->assertNotFound();
        $this->actingAs($this->auteur)->getJson(api("notebooks/{$carnet}"))->assertOk();
        $this->actingAs($this->membre)->getJson(api("notebooks/{$carnet}"))->assertOk(); // son auteur
    });

    it('refuse de partager avec une communauté dont on n’est pas membre', function () {
        $autre = creerCommunaute();

        $this->actingAs($this->auteur)->postJson(api('notebooks'), ['titre' => 'X', 'communaute_id' => $autre->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['communaute_id']);
    });

    it('rend le carnet privé quand l’auteur quitte la communauté', function () {
        $carnet = $this->actingAs($this->membre)->postJson(api('notebooks'), [
            'titre' => 'Mes notes de club', 'communaute_id' => $this->communaute->id,
        ])->json('data.id');

        $this->actingAs($this->membre)->postJson(api("communities/{$this->communaute->slug}/leave"))->assertNoContent();

        expect(CarnetLecture::query()->findOrFail($carnet)->visibilite->value)->toBe('prive');
        $this->actingAs($this->auteur)->getJson(api("notebooks/{$carnet}"))->assertNotFound();
    });

    it('rend le carnet privé quand l’auteur est exclu', function () {
        $exclu = ajouterMembre($this->communaute);
        $carnet = $this->actingAs($exclu->utilisateur)->postJson(api('notebooks'), [
            'titre' => 'Partagé', 'communaute_id' => $this->communaute->id,
        ])->json('data.id');

        $this->actingAs($this->auteur)->deleteJson(api("communities/{$this->communaute->slug}/members/{$exclu->id}"))->assertNoContent();

        expect(CarnetLecture::query()->findOrFail($carnet)->communaute_id)->toBeNull();
        $this->actingAs($this->membre)->getJson(api("communities/{$this->communaute->slug}/notebooks"))->assertJsonCount(0, 'data');
    });

    it('cache le carnet partagé si l’auteur n’est plus membre, même sans mise à jour du partage', function () {
        $carnet = $this->actingAs($this->membre)->postJson(api('notebooks'), [
            'titre' => 'Partagé', 'communaute_id' => $this->communaute->id,
        ])->json('data.id');

        // Adhésion retirée directement en base (sans passer par l'action) : la lecture vérifie quand même.
        MembreCommunaute::sansCloisonnement()->where('user_id', $this->membre->id)->delete();
        $lecteur = ajouterMembre($this->communaute)->utilisateur;

        $this->actingAs($lecteur)->getJson(api("notebooks/{$carnet}"))->assertNotFound();
        $this->actingAs($lecteur)->getJson(api("communities/{$this->communaute->slug}/notebooks"))->assertJsonCount(0, 'data');
    });
});

describe('Isolation des carnets', function () {
    it('rend introuvable le carnet privé d’un autre utilisateur, y compris pour le super administrateur', function () {
        $carnet = $this->actingAs(User::factory()->create())->postJson(api('notebooks'), ['titre' => 'Intime'])->json('data.id');

        $intrus = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['role_plateforme' => RolePlateforme::SuperAdmin])->save();

        foreach ([$intrus, $admin] as $visiteur) {
            $this->actingAs($visiteur)->getJson(api("notebooks/{$carnet}"))->assertNotFound();
            $this->actingAs($visiteur)->patchJson(api("notebooks/{$carnet}"), ['titre' => 'X'])->assertNotFound();
            $this->actingAs($visiteur)->postJson(api("notebooks/{$carnet}/archive"))->assertNotFound();
            $this->actingAs($visiteur)->deleteJson(api("notebooks/{$carnet}"))->assertNotFound();
            $this->actingAs($visiteur)->getJson(api('notebooks'))->assertJsonCount(0, 'data');
        }

        expect(CarnetLecture::query()->findOrFail($carnet)->titre)->toBe('Intime');
    });

    it('ne montre pas aux membres de B un carnet partagé avec A', function () {
        $auteur = User::factory()->create();
        $a = creerCommunaute($auteur);
        $b = creerCommunaute();
        $membreB = ajouterMembre($b, role: RoleCommunaute::Administrateur)->utilisateur;
        $carnet = $this->actingAs($auteur)->postJson(api('notebooks'), ['titre' => 'Club A', 'communaute_id' => $a->id])->json('data.id');

        $this->actingAs($membreB)->getJson(api("notebooks/{$carnet}"))->assertNotFound();
        $this->actingAs($membreB)->getJson(api("communities/{$b->slug}/notebooks"))->assertJsonCount(0, 'data');
        $this->actingAs($membreB)->getJson(api("communities/{$a->slug}/notebooks"))->assertNotFound();
    });

    it('ignore un user_id injecté', function () {
        $victime = User::factory()->create();

        $this->actingAs(User::factory()->create())->postJson(api('notebooks'), ['titre' => 'X', 'user_id' => $victime->id])->assertCreated();

        expect($victime->carnets()->count())->toBe(0);
    });
});
