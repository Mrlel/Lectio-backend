<?php

/*
|--------------------------------------------------------------------------
| Isolation multi-tenant — tests bloquants
|--------------------------------------------------------------------------
|
| Un membre de la communauté A ne doit jamais pouvoir consulter ni modifier
| les données de la communauté B, quelle que soit la façon dont il forge sa
| requête (URL, identifiants, corps de requête).
|
*/

use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\CommunauteCourante;
use App\Support\Tenancy\Exceptions\ContexteCommunauteAbsent;

beforeEach(function () {
    // A : l'attaquant en est propriétaire (droits maximaux dans A).
    $this->attaquant = User::factory()->create();
    $this->communauteA = creerCommunaute($this->attaquant, ['nom' => 'Cercle des lecteurs', 'visibilite' => 'publique']);

    // B : communauté privée dont l'attaquant n'est pas membre.
    $this->proprietaireB = User::factory()->create();
    $this->communauteB = creerCommunaute($this->proprietaireB, ['nom' => 'Club privé B', 'visibilite' => 'privee']);
    $this->membreB = ajouterMembre($this->communauteB);
});

describe('Accès direct aux routes de la communauté B', function () {
    it('renvoie 404 sur chaque route de B', function (string $methode, string $chemin) {
        $url = api("communities/{$this->communauteB->slug}".$chemin);

        $this->actingAs($this->attaquant)->json($methode, $url, [
            'nom' => 'Piraté', 'role' => 'membre', 'password' => 'MotDePasse2026',
            'membre_id' => $this->membreB->id, 'permissions' => ['membre' => ['membres.exclure' => true]],
        ])->assertNotFound();
    })->with([
        'fiche' => ['GET', ''],
        'membres' => ['GET', '/members'],
        'modification' => ['PATCH', ''],
        'suppression' => ['DELETE', ''],
        'fermeture' => ['POST', '/close'],
        'réouverture' => ['POST', '/reopen'],
        'paramètres (lecture)' => ['GET', '/settings'],
        'paramètres (écriture)' => ['PUT', '/settings'],
        'permissions (lecture)' => ['GET', '/permissions'],
        'permissions (écriture)' => ['PUT', '/permissions'],
        'départ' => ['POST', '/leave'],
        'transfert' => ['POST', '/transfer-ownership'],
    ]);

    it('renvoie 404 sur un membre de B ciblé directement', function (string $methode) {
        $this->actingAs($this->attaquant)
            ->json($methode, api("communities/{$this->communauteB->slug}/members/{$this->membreB->id}"), ['role' => 'moderateur'])
            ->assertNotFound();
    })->with(['PATCH', 'DELETE']);

    it('laisse la communauté B intacte après toutes ces tentatives', function () {
        foreach (['PATCH' => '', 'POST' => '/close'] as $methode => $chemin) {
            $this->actingAs($this->attaquant)->json($methode, api("communities/{$this->communauteB->slug}{$chemin}"), ['nom' => 'Piraté']);
        }

        $b = $this->communauteB->refresh();
        expect($b->nom)->toBe('Club privé B')->and($b->statut->value)->toBe('active');
    });
});

describe('Ressources de B atteintes à travers la communauté A (IDOR)', function () {
    it('ne trouve pas un membre de B via l’URL de A', function (string $methode) {
        $this->actingAs($this->attaquant)
            ->json($methode, api("communities/{$this->communauteA->slug}/members/{$this->membreB->id}"), ['role' => 'moderateur'])
            ->assertNotFound();

        expect(MembreCommunaute::sansCloisonnement()->find($this->membreB->id)?->estActif())->toBeTrue();
    })->with(['PATCH', 'DELETE']);

    it('ne transfère pas la propriété de A à un membre de B', function () {
        $this->actingAs($this->attaquant)->postJson(api("communities/{$this->communauteA->slug}/transfer-ownership"), [
            'membre_id' => $this->membreB->id,
            'password' => 'MotDePasse2026',
        ])->assertNotFound();

        expect($this->communauteA->refresh()->proprietaire_id)->toBe($this->attaquant->id);
    });

    it('ne liste que les membres de A', function () {
        $ids = collect($this->actingAs($this->attaquant)->getJson(api("communities/{$this->communauteA->slug}/members"))
            ->assertOk()->json('data'))->pluck('id');

        expect($ids)->toHaveCount(1)->not->toContain($this->membreB->id);
    });
});

describe('Données transmises par le client', function () {
    it('ignore un communaute_id injecté dans le corps des requêtes', function () {
        $this->actingAs($this->attaquant)->putJson(api("communities/{$this->communauteA->slug}/settings"), [
            'communaute_id' => $this->communauteB->id,
            'regles' => 'Règles de A',
        ])->assertOk();

        $this->actingAs($this->attaquant)->patchJson(api("communities/{$this->communauteA->slug}"), [
            'id' => $this->communauteB->id,
            'slug' => $this->communauteB->slug,
            'proprietaire_id' => $this->membreB->user_id,
            'description' => 'Description de A',
        ])->assertOk();

        expect($this->communauteA->refresh()->proprietaire_id)->toBe($this->attaquant->id)
            ->and($this->communauteA->slug)->toBe('cercle-des-lecteurs')
            ->and($this->communauteB->refresh()->description)->not->toBe('Description de A');
    });

    it('n’ouvre pas B à un membre exclu de B, même avec un en-tête forgé', function () {
        $this->actingAs($this->proprietaireB)
            ->deleteJson(api("communities/{$this->communauteB->slug}/members/{$this->membreB->id}"))
            ->assertNoContent();

        $this->actingAs($this->membreB->utilisateur)
            ->withHeader('X-Communaute', $this->communauteB->id)
            ->getJson(api("communities/{$this->communauteB->slug}/members"))
            ->assertNotFound();
    });
});

describe('Recherche et listes', function () {
    it('n’expose jamais une communauté privée dans la découverte ni la recherche', function () {
        $resultats = $this->actingAs($this->attaquant)->getJson(api('communities?q=Club'))->assertOk()->json('data');

        expect(collect($resultats)->pluck('id'))->not->toContain($this->communauteB->id);
    });

    it('ne fait apparaître B dans « mes communautés » que pour ses membres', function () {
        $ids = collect($this->actingAs($this->attaquant)->getJson(api('my-communities'))->json('data'))->pluck('id');

        expect($ids->all())->toBe([$this->communauteA->id]);
    });
});

describe('Séparation de l’administration globale', function () {
    it('ne donne au super administrateur aucun accès implicite aux communautés', function () {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->getJson(api("communities/{$this->communauteB->slug}/members"))->assertNotFound();
        $this->actingAs($superAdmin)->getJson(api("communities/{$this->communauteB->slug}"))->assertNotFound();
    });

    it('n’accorde l’administration de la plateforme qu’au super administrateur actif', function () {
        $proprietaireCommunaute = $this->attaquant;
        $superAdmin = User::factory()->superAdmin()->create();
        $superAdminSuspendu = User::factory()->superAdmin()->suspendu()->create();

        expect($superAdmin->can('administrer-plateforme'))->toBeTrue()
            ->and($proprietaireCommunaute->can('administrer-plateforme'))->toBeFalse()
            ->and($superAdminSuspendu->can('administrer-plateforme'))->toBeFalse();
    });
});

describe('Garde-fous du cloisonnement', function () {
    it('échoue fermé : aucune lecture de données communautaires sans communauté active', function () {
        expect(fn () => MembreCommunaute::query()->get())->toThrow(ContexteCommunauteAbsent::class);
    });

    it('limite les lectures à la communauté active', function () {
        $contexte = app(CommunauteCourante::class);

        $ids = $contexte->executerPour($this->communauteA, fn () => MembreCommunaute::query()->pluck('communaute_id')->unique()->all());

        expect($ids)->toBe([$this->communauteA->id]);
    });

    it('impose la communauté active à toute création, quoi qu’indique le code appelant', function () {
        $nouveau = User::factory()->create();

        $membre = app(CommunauteCourante::class)->executerPour($this->communauteA, function () use ($nouveau) {
            $membre = new MembreCommunaute;
            $membre->forceFill([
                'communaute_id' => $this->communauteB->id,
                'user_id' => $nouveau->id,
                'role_id' => Role::idPour(RoleCommunaute::Membre),
                'rejoint_le' => now(),
            ])->save();

            return $membre;
        });

        expect($membre->communaute_id)->toBe($this->communauteA->id);
    });

    it('interdit de déplacer une ressource vers une autre communauté', function () {
        $contexte = app(CommunauteCourante::class);

        expect(fn () => $contexte->executerPour($this->communauteB, function () {
            $membre = MembreCommunaute::query()->findOrFail($this->membreB->id);
            $membre->forceFill(['communaute_id' => $this->communauteA->id])->save();
        }))->toThrow(LogicException::class);
    });

    it('ne laisse pas une requête hériter de la communauté active d’une requête précédente', function () {
        $this->actingAs($this->attaquant)->getJson(api("communities/{$this->communauteA->slug}/members"))->assertOk();

        $this->actingAs($this->membreB->utilisateur)->getJson(api("communities/{$this->communauteB->slug}/members"))
            ->assertOk()->assertJsonCount(2, 'data');

        expect(app(CommunauteCourante::class)->id())->toBe($this->communauteB->id);
        $this->actingAs($this->attaquant)->getJson(api('my-communities'))->assertOk();
        expect(app(CommunauteCourante::class)->existe())->toBeFalse();
    });

    it('protège aussi une communauté supprimée ou suspendue', function () {
        $this->communauteA->forceFill(['statut' => 'suspendue'])->save();

        $this->actingAs($this->attaquant)->getJson(api("communities/{$this->communauteA->slug}/members"))->assertNotFound();
        expect(Communaute::query()->decouvrables()->pluck('id'))->not->toContain($this->communauteA->id);
    });
});

describe('Bibliothèques personnelles', function () {
    it('rend introuvable le livre de la bibliothèque d’un autre utilisateur', function () {
        $entree = ajouterLivre($proprietaire = User::factory()->create(), ['titre' => 'Mon livre'], ['statut' => 'en_cours']);
        $intrus = User::factory()->create();

        $this->actingAs($intrus)->getJson(api("my-library/{$entree->id}"))->assertNotFound();
        $this->actingAs($intrus)->patchJson(api("my-library/{$entree->id}"), ['statut' => 'abandonne'])->assertNotFound();
        $this->actingAs($intrus)->deleteJson(api("my-library/{$entree->id}"))->assertNotFound();
        $this->actingAs($intrus)->getJson(api('my-library'))->assertOk()->assertJsonCount(0, 'data');

        expect($entree->refresh()->statut->value)->toBe('en_cours')
            ->and($proprietaire->bibliotheque()->count())->toBe(1);
    });

    it('ignore un user_id injecté lors d’un ajout', function () {
        $victime = User::factory()->create();
        $attaquant = User::factory()->create();

        $this->actingAs($attaquant)->postJson(api('my-library'), [
            'user_id' => $victime->id,
            'livre' => ['titre' => 'Injecté', 'auteurs' => [['nom' => 'Personne Anonyme']]],
            'statut' => 'a_lire', 'format' => 'papier',
        ])->assertCreated();

        expect($victime->bibliotheque()->count())->toBe(0)->and($attaquant->bibliotheque()->count())->toBe(1);
    });

    it('n’ouvre la bibliothèque qu’aux utilisateurs connectés', function () {
        $this->getJson(api('my-library'))->assertUnauthorized();
        $this->getJson(api('books?q=lettre'))->assertUnauthorized();
    });
});
