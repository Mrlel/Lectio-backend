<?php

use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\User;

describe('Création', function () {
    it('crée une communauté dont le créateur devient propriétaire', function () {
        $utilisateur = User::factory()->create();

        $reponse = $this->actingAs($utilisateur)->postJson(api('communities'), [
            'nom' => 'Club littéraire d’Abidjan',
            'description' => 'Un jeudi sur deux.',
            'visibilite' => 'privee',
            'mode_adhesion' => 'sur_invitation',
        ])->assertCreated()
            ->assertJsonPath('data.nom', 'Club littéraire d’Abidjan')
            ->assertJsonPath('data.slug', 'club-litteraire-dabidjan')
            ->assertJsonPath('data.mon_role.code', 'proprietaire')
            ->assertJsonPath('data.nombre_membres', 1);

        expect($reponse->json('data.mes_permissions'))->toContain('communaute.modifier', 'membres.exclure');

        $communaute = Communaute::query()->where('slug', 'club-litteraire-dabidjan')->firstOrFail();
        expect($communaute->proprietaire_id)->toBe($utilisateur->id);
    });

    it('génère un identifiant d’URL unique', function () {
        $utilisateur = User::factory()->create();
        $donnees = ['nom' => 'Cercle des lecteurs', 'visibilite' => 'publique'];

        $premier = $this->actingAs($utilisateur)->postJson(api('communities'), $donnees)->json('data.slug');
        $second = $this->actingAs($utilisateur)->postJson(api('communities'), $donnees)->json('data.slug');

        expect($premier)->toBe('cercle-des-lecteurs')->and($second)->not->toBe($premier);
    });

    it('valide les données', function () {
        $this->actingAs(User::factory()->create())
            ->postJson(api('communities'), ['nom' => 'ab', 'visibilite' => 'secrete'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nom', 'visibilite']);
    });

    it('ignore un propriétaire ou un statut imposés par le client', function () {
        $utilisateur = User::factory()->create();
        $autre = User::factory()->create();

        $slug = $this->actingAs($utilisateur)->postJson(api('communities'), [
            'nom' => 'Tentative', 'visibilite' => 'publique',
            'proprietaire_id' => $autre->id, 'statut' => 'suspendue', 'nombre_membres' => 9999,
        ])->assertCreated()->json('data.slug');

        $communaute = Communaute::query()->where('slug', $slug)->firstOrFail();
        expect($communaute->proprietaire_id)->toBe($utilisateur->id)
            ->and($communaute->statut->value)->toBe('active')
            ->and($communaute->nombre_membres)->toBe(1);
    });
});

describe('Découverte et consultation', function () {
    it('ne liste que les communautés publiques et actives', function () {
        creerCommunaute(donnees: ['nom' => 'Passionnés de philosophie', 'visibilite' => 'publique']);
        creerCommunaute(donnees: ['nom' => 'Club secret', 'visibilite' => 'privee']);
        $fermee = creerCommunaute(donnees: ['nom' => 'Club fermé', 'visibilite' => 'publique']);
        $fermee->forceFill(['statut' => 'fermee'])->save();

        $noms = collect($this->actingAs(User::factory()->create())->getJson(api('communities'))->assertOk()->json('data'))
            ->pluck('nom');

        expect($noms->all())->toBe(['Passionnés de philosophie']);
    });

    it('recherche par nom ou description', function () {
        creerCommunaute(donnees: ['nom' => 'Poésie du dimanche', 'visibilite' => 'publique']);
        creerCommunaute(donnees: ['nom' => 'Romans policiers', 'visibilite' => 'publique']);

        $this->actingAs(User::factory()->create())->getJson(api('communities?q=poésie'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nom', 'Poésie du dimanche');
    });

    it('présente une communauté publique à un non-membre sans informations internes', function () {
        $communaute = creerCommunaute(donnees: ['visibilite' => 'publique']);

        $this->actingAs(User::factory()->create())->getJson(api("communities/{$communaute->slug}"))
            ->assertOk()
            ->assertJsonPath('data.nom', $communaute->nom)
            ->assertJsonMissingPath('data.mon_role')
            ->assertJsonMissingPath('data.mes_permissions');
    });

    it('rend une communauté privée introuvable pour un non-membre', function () {
        $communaute = creerCommunaute(donnees: ['visibilite' => 'privee']);

        $this->actingAs(User::factory()->create())->getJson(api("communities/{$communaute->slug}"))
            ->assertNotFound();
    });

    it('liste les communautés de l’utilisateur avec son rôle', function () {
        $utilisateur = User::factory()->create();
        creerCommunaute($utilisateur, ['nom' => 'Ma communauté']);
        ajouterMembre(creerCommunaute(donnees: ['nom' => 'Autre club', 'visibilite' => 'privee']), $utilisateur, RoleCommunaute::Moderateur);
        creerCommunaute(donnees: ['nom' => 'Pas la mienne']);

        $reponse = $this->actingAs($utilisateur)->getJson(api('my-communities'))->assertOk();

        expect(collect($reponse->json('data'))->mapWithKeys(fn ($c) => [$c['nom'] => $c['mon_role']['code']])->all())
            ->toBe(['Autre club' => 'moderateur', 'Ma communauté' => 'proprietaire']);
    });
});

describe('Gestion', function () {
    it('permet à un administrateur de modifier la communauté', function () {
        $communaute = creerCommunaute();
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)->patchJson(api("communities/{$communaute->slug}"), ['description' => 'Nouvelle description'])
            ->assertOk()->assertJsonPath('data.description', 'Nouvelle description');
    });

    it('refuse la modification à un simple membre', function () {
        $communaute = creerCommunaute();
        $membre = ajouterMembre($communaute);

        $this->actingAs($membre->utilisateur)->patchJson(api("communities/{$communaute->slug}"), ['nom' => 'Pris'])
            ->assertForbidden();
    });

    it('modifie les paramètres de la communauté', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);

        $this->actingAs($proprietaire)->putJson(api("communities/{$communaute->slug}/settings"), [
            'mode_adhesion' => 'sur_invitation',
            'membres_peuvent_inviter' => true,
            'regles' => 'Bienveillance avant tout.',
        ])->assertOk()
            ->assertJsonPath('data.mode_adhesion', 'sur_invitation')
            ->assertJsonPath('data.membres_peuvent_inviter', true);
    });

    it('réserve la fermeture au propriétaire et masque la communauté fermée aux membres', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $admin = ajouterMembre($communaute, role: RoleCommunaute::Administrateur);

        $this->actingAs($admin->utilisateur)->postJson(api("communities/{$communaute->slug}/close"))->assertForbidden();
        $this->actingAs($proprietaire)->postJson(api("communities/{$communaute->slug}/close"))
            ->assertOk()->assertJsonPath('data.statut', 'fermee');

        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))->assertNotFound();

        $this->actingAs($proprietaire)->postJson(api("communities/{$communaute->slug}/reopen"))
            ->assertOk()->assertJsonPath('data.statut', 'active');
        $this->actingAs($admin->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))->assertOk();
    });

    it('supprime la communauté après confirmation du mot de passe du propriétaire', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);

        $this->actingAs($proprietaire)->deleteJson(api("communities/{$communaute->slug}"), ['password' => 'faux'])
            ->assertUnprocessable();
        $this->actingAs($proprietaire)->deleteJson(api("communities/{$communaute->slug}"), ['password' => 'MotDePasse2026'])
            ->assertNoContent();

        expect(Communaute::query()->find($communaute->id))->toBeNull()
            ->and(Communaute::withTrashed()->find($communaute->id))->not->toBeNull();
        $this->actingAs($proprietaire)->getJson(api("communities/{$communaute->slug}"))->assertNotFound();
    });
});

describe('Membres', function () {
    it('liste les membres sans exposer leurs adresses e-mail', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $membre = ajouterMembre($communaute);

        $reponse = $this->actingAs($membre->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role.code', 'proprietaire');

        expect($reponse->getContent())->not->toContain($proprietaire->email);
    });

    it('permet de quitter une communauté, sauf au propriétaire', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $membre = ajouterMembre($communaute);

        $this->actingAs($proprietaire)->postJson(api("communities/{$communaute->slug}/leave"))
            ->assertUnprocessable();

        $this->actingAs($membre->utilisateur)->postJson(api("communities/{$communaute->slug}/leave"))->assertNoContent();

        expect(MembreCommunaute::sansCloisonnement()->find($membre->id))->toBeNull()
            ->and($communaute->refresh()->nombre_membres)->toBe(1);
        $this->actingAs($membre->utilisateur)->getJson(api("communities/{$communaute->slug}/members"))->assertNotFound();
    });

    it('transfère la propriété à un autre membre', function () {
        $proprietaire = User::factory()->create();
        $communaute = creerCommunaute($proprietaire);
        $membre = ajouterMembre($communaute);

        $this->actingAs($proprietaire)->postJson(api("communities/{$communaute->slug}/transfer-ownership"), [
            'membre_id' => $membre->id,
            'password' => 'MotDePasse2026',
        ])->assertOk()->assertJsonPath('data.mon_role.code', 'administrateur');

        expect($communaute->refresh()->proprietaire_id)->toBe($membre->user_id);
        $this->actingAs($proprietaire)->postJson(api("communities/{$communaute->slug}/leave"))->assertNoContent();
    });
});
