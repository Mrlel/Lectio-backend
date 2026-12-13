<?php

use App\Models\Auteur;
use App\Models\Genre;
use App\Models\Livre;
use App\Models\LivreBibliotheque;
use App\Models\User;
use Illuminate\Support\Carbon;

function ficheComplete(array $surcharges = []): array
{
    return array_merge([
        'titre' => 'Une si longue lettre',
        'sous_titre' => null,
        'description' => 'Roman épistolaire.',
        'isbn' => '978-2-07-036024-6',
        'editeur' => 'Le Serpent à plumes',
        'annee_publication' => 1979,
        'langue' => 'fr',
        'nombre_pages' => 160,
        'categorie_id' => 1,
        'genres' => [Genre::query()->where('slug', 'roman-epistolaire')->value('id')],
        'auteurs' => [['nom' => 'Mariama Bâ']],
    ], $surcharges);
}

describe('Ajout d’un livre', function () {
    it('crée la fiche du catalogue et l’entrée personnelle', function () {
        $utilisateur = User::factory()->create();

        $reponse = $this->actingAs($utilisateur)->postJson(api('my-library'), [
            'livre' => ficheComplete(),
            'statut' => 'en_cours',
            'format' => 'papier',
            'page_actuelle' => 40,
        ])->assertCreated()
            ->assertJsonPath('data.statut', 'en_cours')
            ->assertJsonPath('data.progression', 25)
            ->assertJsonPath('data.commence_le', now()->toDateString())
            ->assertJsonPath('data.peut_modifier_fiche', true)
            ->assertJsonPath('data.livre.titre', 'Une si longue lettre')
            ->assertJsonPath('data.livre.isbn_13', '9782070360246')
            ->assertJsonPath('data.livre.isbn_10', '2070360245')
            ->assertJsonPath('data.livre.auteurs.0.nom_complet', 'Mariama Bâ')
            ->assertJsonPath('data.livre.genres.0.nom', 'Roman épistolaire')
            ->assertJsonPath('data.livre.categorie.id', 1);

        $livre = Livre::query()->findOrFail($reponse->json('data.livre.id'));
        expect($livre->cree_par_id)->toBe($utilisateur->id)
            ->and($utilisateur->bibliotheque()->count())->toBe(1);
    });

    it('réutilise la fiche existante pour un même ISBN, sans duplication', function () {
        $premier = User::factory()->create();
        $second = User::factory()->create();
        ajouterLivre($premier, ['isbn' => '9782070360246', 'titre' => 'Une si longue lettre']);

        $this->actingAs($second)->postJson(api('my-library'), [
            'livre' => ficheComplete(['titre' => 'Titre saisi autrement', 'isbn' => '2070360245']),
            'statut' => 'a_lire',
            'format' => 'numerique',
        ])->assertCreated()->assertJsonPath('data.livre.titre', 'Une si longue lettre');

        expect(Livre::query()->count())->toBe(1)
            ->and(LivreBibliotheque::query()->count())->toBe(2);
    });

    it('ajoute une fiche du catalogue par son identifiant', function () {
        $livre = ajouterLivre(User::factory()->create())->livre;
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)->postJson(api('my-library'), [
            'livre_id' => $livre->id,
            'statut' => 'termine',
            'format' => 'audio',
            'appreciation' => 5,
        ])->assertCreated()
            ->assertJsonPath('data.livre.id', $livre->id)
            ->assertJsonPath('data.termine_le', now()->toDateString())
            ->assertJsonPath('data.progression', 100)
            ->assertJsonPath('data.peut_modifier_fiche', false);
    });

    it('refuse d’ajouter deux fois le même livre', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create());

        $this->actingAs($utilisateur)->postJson(api('my-library'), [
            'livre_id' => $entree->livre_id, 'statut' => 'a_lire', 'format' => 'papier',
        ])->assertUnprocessable()->assertJsonValidationErrors(['livre_id']);
    });

    it('rapproche les auteurs sans tenir compte de la casse ni des espaces', function () {
        $utilisateur = User::factory()->create();
        ajouterLivre($utilisateur, ['auteurs' => [['nom' => 'Cheikh Hamidou Kane']]]);
        ajouterLivre($utilisateur, ['auteurs' => [['nom' => '  cheikh   hamidou KANE ']]]);

        expect(Auteur::query()->count())->toBe(1)
            ->and(Auteur::query()->value('nom_tri'))->toBe('Kane, Cheikh Hamidou');
    });

    it('valide les données', function (array $donnees, array $erreurs) {
        $this->actingAs(User::factory()->create())
            ->postJson(api('my-library'), $donnees)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($erreurs);
    })->with([
        'rien' => [[], ['livre_id', 'livre', 'statut', 'format']],
        'fiche sans titre ni auteur' => [['livre' => ['isbn' => null], 'statut' => 'a_lire', 'format' => 'papier'], ['livre.titre', 'livre.auteurs']],
        'ISBN invalide' => [['livre' => ['titre' => 'X', 'auteurs' => [['nom' => 'Yo Yo']], 'isbn' => '9782070360245'], 'statut' => 'a_lire', 'format' => 'papier'], ['livre.isbn']],
        'statut inconnu' => [['livre' => ['titre' => 'X', 'auteurs' => [['nom' => 'Yo Yo']]], 'statut' => 'lu', 'format' => 'papier'], ['statut']],
        'appréciation hors bornes' => [['livre' => ['titre' => 'X', 'auteurs' => [['nom' => 'Yo Yo']]], 'statut' => 'termine', 'format' => 'papier', 'appreciation' => 6], ['appreciation']],
        'date future' => [['livre' => ['titre' => 'X', 'auteurs' => [['nom' => 'Yo Yo']]], 'statut' => 'en_cours', 'format' => 'papier', 'commence_le' => '2999-01-01'], ['commence_le']],
        'les deux modes à la fois' => [['livre_id' => '01a259db-8f95-7bf7-8353-9dbc86babcd8', 'livre' => ['titre' => 'X'], 'statut' => 'a_lire', 'format' => 'papier'], ['livre_id']],
        'catégorie inconnue' => [['livre' => ['titre' => 'X', 'auteurs' => [['nom' => 'Yo Yo']], 'categorie_id' => 999], 'statut' => 'a_lire', 'format' => 'papier'], ['livre.categorie_id']],
    ]);

    it('refuse une page au-delà du nombre de pages du livre', function () {
        $this->actingAs(User::factory()->create())->postJson(api('my-library'), [
            'livre' => ficheComplete(['nombre_pages' => 100, 'isbn' => null]),
            'statut' => 'en_cours', 'format' => 'papier', 'page_actuelle' => 101,
        ])->assertUnprocessable()->assertJsonValidationErrors(['page_actuelle']);

        expect(Livre::query()->count())->toBe(0); // transaction annulée
    });

    it('exige une adresse e-mail vérifiée pour ajouter un livre', function () {
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson(api('my-library'), ['livre' => ficheComplete(), 'statut' => 'a_lire', 'format' => 'papier'])
            ->assertForbidden()->assertJsonPath('code', 'email_non_verifie');
    });
});

describe('Liste, recherche, filtres et tri', function () {
    beforeEach(function () {
        $this->utilisateur = User::factory()->create();
        $roman = Genre::query()->where('slug', 'litterature-africaine')->value('id');

        Carbon::setTestNow('2026-01-10 10:00:00');
        $this->lettre = ajouterLivre($this->utilisateur, ['titre' => 'Une si longue lettre', 'auteurs' => [['nom' => 'Mariama Bâ']], 'genres' => [$roman]], ['statut' => 'termine']);
        Carbon::setTestNow('2026-01-11 10:00:00');
        $this->aventure = ajouterLivre($this->utilisateur, ['titre' => 'L’Aventure ambiguë', 'auteurs' => [['nom' => 'Cheikh Hamidou Kane']], 'genres' => [$roman]], ['statut' => 'en_cours']);
        Carbon::setTestNow('2026-01-12 10:00:00');
        $this->climbie = ajouterLivre($this->utilisateur, ['titre' => 'Climbié', 'auteurs' => [['nom' => 'Bernard Dadié']], 'isbn' => '9782070360246']);
        Carbon::setTestNow();

        // Bruit : la bibliothèque d'un autre lecteur ne doit jamais apparaître.
        ajouterLivre(User::factory()->create(), ['titre' => 'Une lettre étrangère']);
    });

    it('liste uniquement ses livres, du plus récent au plus ancien, avec les compteurs', function () {
        $this->actingAs($this->utilisateur)->getJson(api('my-library'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.livre.titre', 'Climbié')
            ->assertJsonPath('compteurs', ['tous' => 3, 'a_lire' => 1, 'en_cours' => 1, 'termine' => 1, 'abandonne' => 0, 'en_pause' => 0]);
    });

    it('recherche par titre, auteur ou ISBN', function (string $q, string $titre) {
        $this->actingAs($this->utilisateur)->getJson(api('my-library?q='.urlencode($q)))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.livre.titre', $titre);
    })->with([
        'titre' => ['lettre', 'Une si longue lettre'],
        'auteur' => ['hamidou', 'L’Aventure ambiguë'],
        'ISBN avec tirets' => ['978-2-07-036024-6', 'Climbié'],
    ]);

    it('neutralise les jokers de recherche', function () {
        $this->actingAs($this->utilisateur)->getJson(api('my-library?q=%25'))->assertOk()->assertJsonCount(0, 'data');
    });

    it('filtre par statut, auteur et genre', function () {
        $kane = Auteur::query()->where('nom_complet', 'Cheikh Hamidou Kane')->value('id');
        $genre = Genre::query()->where('slug', 'litterature-africaine')->value('id');

        $this->actingAs($this->utilisateur)->getJson(api('my-library?statut=termine'))
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.livre.titre', 'Une si longue lettre')
            ->assertJsonPath('compteurs.tous', 3);
        $this->getJson(api("my-library?auteur={$kane}"))->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.livre.titre', 'L’Aventure ambiguë');
        $this->getJson(api("my-library?genre={$genre}"))->assertJsonCount(2, 'data')
            ->assertJsonPath('compteurs.tous', 2);
    });

    it('trie par date de lecture puis par titre', function () {
        $this->actingAs($this->utilisateur)->getJson(api('my-library?tri=lecture'))
            ->assertJsonPath('data.0.livre.titre', 'L’Aventure ambiguë')
            ->assertJsonPath('data.2.livre.titre', 'Climbié'); // jamais lu : en dernier
        $this->getJson(api('my-library?tri=titre'))
            ->assertJsonPath('data.0.livre.titre', 'Climbié')
            ->assertJsonPath('data.2.livre.titre', 'Une si longue lettre');
    });

    it('propose comme filtres les auteurs et genres de sa bibliothèque uniquement', function () {
        $reponse = $this->actingAs($this->utilisateur)->getJson(api('my-library/filters'))->assertOk();

        expect(collect($reponse->json('data.auteurs'))->pluck('nom_complet')->all())
            ->toBe(['Mariama Bâ', 'Bernard Dadié', 'Cheikh Hamidou Kane'])
            ->and(collect($reponse->json('data.genres'))->pluck('nom')->all())->toBe(['Littérature africaine']);
    });
});

describe('Fiche, suivi et retrait', function () {
    it('affiche la fiche détaillée', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create(), ficheComplete());

        $this->actingAs($utilisateur)->getJson(api("my-library/{$entree->id}"))
            ->assertOk()->assertJsonPath('data.id', $entree->id)
            ->assertJsonPath('data.livre.editeur', 'Le Serpent à plumes');
    });

    it('met à jour le suivi et en déduit les dates', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create(), ['nombre_pages' => 200]);

        $this->actingAs($utilisateur)->patchJson(api("my-library/{$entree->id}"), ['statut' => 'en_cours', 'page_actuelle' => 50])
            ->assertOk()->assertJsonPath('data.progression', 25)
            ->assertJsonPath('data.commence_le', now()->toDateString());
        expect($entree->refresh()->derniere_lecture_le)->not->toBeNull();

        $this->patchJson(api("my-library/{$entree->id}"), ['statut' => 'termine', 'appreciation' => 4])
            ->assertOk()->assertJsonPath('data.page_actuelle', 200)
            ->assertJsonPath('data.termine_le', now()->toDateString());

        // Relecture : la date de fin disparaît.
        $this->patchJson(api("my-library/{$entree->id}"), ['statut' => 'en_cours'])
            ->assertOk()->assertJsonPath('data.termine_le', null);
    });

    it('refuse une date de fin antérieure au début', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create());

        $this->actingAs($utilisateur)->patchJson(api("my-library/{$entree->id}"), [
            'statut' => 'termine', 'commence_le' => '2025-05-10', 'termine_le' => '2025-05-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['termine_le']);
    });

    it('retire le livre et nettoie une fiche orpheline qu’il avait créée', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create());

        $this->actingAs($utilisateur)->deleteJson(api("my-library/{$entree->id}"))->assertNoContent();

        expect(LivreBibliotheque::query()->count())->toBe(0)
            ->and(Livre::query()->count())->toBe(0)
            ->and(Livre::withTrashed()->count())->toBe(1);
    });

    it('conserve la fiche si un autre lecteur la possède', function () {
        $entree = ajouterLivre($createur = User::factory()->create());
        $this->actingAs($autre = User::factory()->create())->postJson(api('my-library'), [
            'livre_id' => $entree->livre_id, 'statut' => 'a_lire', 'format' => 'papier',
        ])->assertCreated();

        $this->actingAs($createur)->deleteJson(api("my-library/{$entree->id}"))->assertNoContent();

        expect(Livre::query()->count())->toBe(1)->and($autre->bibliotheque()->count())->toBe(1);
    });

    it('rétablit une fiche retirée du catalogue lorsqu’on la rajoute par son ISBN', function () {
        $entree = ajouterLivre($utilisateur = User::factory()->create(), ['isbn' => '9782070360246']);
        $this->actingAs($utilisateur)->deleteJson(api("my-library/{$entree->id}"))->assertNoContent();

        $this->postJson(api('my-library'), ['livre' => ficheComplete(), 'statut' => 'a_lire', 'format' => 'papier'])
            ->assertCreated()->assertJsonPath('data.livre.id', $entree->livre_id);
    });
});
