<?php

use App\Enums\RolePlateforme;
use App\Models\Livre;
use App\Models\User;
use App\Services\Isbn;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

describe('ISBN', function () {
    it('valide la clé de contrôle et convertit entre ISBN-10 et ISBN-13', function () {
        expect(Isbn::normaliser('978-2-07-036024-6'))->toBe(['isbn_13' => '9782070360246', 'isbn_10' => '2070360245'])
            ->and(Isbn::normaliser('2 07 036024 5'))->toBe(['isbn_13' => '9782070360246', 'isbn_10' => '2070360245'])
            ->and(Isbn::normaliser('080442957X'))->toBe(['isbn_13' => '9780804429573', 'isbn_10' => '080442957X'])
            ->and(Isbn::normaliser('9791032305690'))->toBe(['isbn_13' => '9791032305690', 'isbn_10' => null])
            ->and(Isbn::estValide('9782070360245'))->toBeFalse()
            ->and(Isbn::estValide('abc'))->toBeFalse();
    });
});

describe('Recherche dans le catalogue', function () {
    it('trouve les fiches existantes et signale celles déjà dans ma bibliothèque', function () {
        $moi = User::factory()->create();
        $mienne = ajouterLivre($moi, ['titre' => 'L’Enfant noir', 'auteurs' => [['nom' => 'Camara Laye']]]);
        ajouterLivre(User::factory()->create(), ['titre' => 'Le Regard du roi', 'auteurs' => [['nom' => 'Camara Laye']]]);
        ajouterLivre(User::factory()->create(), ['titre' => 'Sans rapport', 'auteurs' => [['nom' => 'Personne Autre']]]);

        $reponse = $this->actingAs($moi)->getJson(api('books?q=camara'))->assertOk()->assertJsonCount(2, 'data');

        $resultats = collect($reponse->json('data'))->keyBy('titre');
        expect($resultats['L’Enfant noir']['mon_entree_id'])->toBe($mienne->id)
            ->and($resultats['Le Regard du roi']['mon_entree_id'])->toBeNull();
    });

    it('n’expose pas le contenu des bibliothèques des autres', function () {
        ajouterLivre(User::factory()->create(), ['titre' => 'Livre partagé'], ['statut' => 'en_cours', 'appreciation' => 2]);

        $reponse = $this->actingAs(User::factory()->create())->getJson(api('books?q=partagé'))->assertOk();

        expect($reponse->json('data.0'))->not->toHaveKeys(['statut', 'appreciation', 'user_id', 'cree_par_id']);
    });

    it('exige au moins deux caractères', function () {
        $this->actingAs(User::factory()->create())->getJson(api('books?q=a'))->assertUnprocessable();
    });

    it('fournit les référentiels et des suggestions d’auteurs', function () {
        $utilisateur = User::factory()->create();
        ajouterLivre($utilisateur, ['auteurs' => [['nom' => 'Ahmadou Kourouma']]]);

        $this->actingAs($utilisateur)->getJson(api('categories'))->assertOk()->assertJsonPath('data.0.nom', 'Roman');
        $this->getJson(api('genres'))->assertOk()->assertJsonCount(24, 'data');
        $this->getJson(api('authors?q=kour'))->assertOk()->assertJsonPath('data.0.nom_complet', 'Ahmadou Kourouma');
    });
});

describe('Pré-remplissage par ISBN', function () {
    beforeEach(fn () => Cache::flush());

    it('propose d’abord la fiche déjà présente au catalogue', function () {
        $livre = ajouterLivre(User::factory()->create(), ['isbn' => '9782070360246'])->livre;
        Http::fake();

        $this->actingAs(User::factory()->create())->getJson(api('books/isbn-lookup?isbn=2070360245'))
            ->assertOk()->assertJsonPath('data.source', 'catalogue')->assertJsonPath('data.livre.id', $livre->id);

        Http::assertNothingSent();
    });

    it('interroge Open Library en ne transmettant que l’ISBN', function () {
        Http::fake(['openlibrary.org/*' => Http::response(['ISBN:9782070360246' => [
            'title' => 'Une si longue lettre',
            'authors' => [['name' => 'Mariama Bâ']],
            'publishers' => [['name' => 'Le Serpent à plumes']],
            'publish_date' => 'mars 2001',
            'number_of_pages' => 165,
        ]])]);

        $this->actingAs(User::factory()->create())->getJson(api('books/isbn-lookup?isbn=978-2-07-036024-6'))
            ->assertOk()
            ->assertJsonPath('data.source', 'open_library')
            ->assertJsonPath('data.proposition', [
                'titre' => 'Une si longue lettre', 'sous_titre' => null, 'auteurs' => ['Mariama Bâ'],
                'editeur' => 'Le Serpent à plumes', 'annee_publication' => 2001, 'nombre_pages' => 165,
                'isbn' => '9782070360246',
            ]);

        Http::assertSent(fn (RequeteHttp $requete) => $requete['bibkeys'] === 'ISBN:9782070360246'
            && ! str_contains($requete->url(), '@')
            && $requete->header('Cookie') === []);
    });

    it('répond proprement si rien n’est trouvé ou si le service est injoignable', function () {
        Http::fake(['openlibrary.org/*' => Http::response([], 200)]);
        $this->actingAs(User::factory()->create())->getJson(api('books/isbn-lookup?isbn=9782070360246'))
            ->assertNotFound()->assertJsonPath('message', 'Aucune information trouvée pour cet ISBN : vous pouvez saisir la fiche vous-même.');

        Cache::flush();
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $this->getJson(api('books/isbn-lookup?isbn=9782070360246'))->assertNotFound();
    });

    it('n’appelle pas le service s’il est désactivé', function () {
        config(['services.open_library.actif' => false]);
        Http::fake();

        $this->actingAs(User::factory()->create())->getJson(api('books/isbn-lookup?isbn=9782070360246'))->assertNotFound();
        Http::assertNothingSent();
    });

    it('rejette un ISBN invalide', function () {
        $this->actingAs(User::factory()->create())->getJson(api('books/isbn-lookup?isbn=1234'))
            ->assertUnprocessable()->assertJsonValidationErrors(['isbn']);
    });
});

describe('Modification de la fiche globale', function () {
    it('est permise au créateur tant que personne d’autre n’a le livre', function () {
        $entree = ajouterLivre($createur = User::factory()->create(), ['titre' => 'Titre fautif']);

        $this->actingAs($createur)->patchJson(api("books/{$entree->livre_id}"), [
            'titre' => 'Titre corrigé',
            'auteurs' => [['nom' => 'Aimé Césaire'], ['nom' => 'Une Traductrice', 'role' => 'traducteur']],
        ])->assertOk()
            ->assertJsonPath('data.titre', 'Titre corrigé')
            ->assertJsonPath('data.auteurs.1.role', 'traducteur');
    });

    it('est refusée au créateur dès qu’un autre lecteur a ajouté le livre', function () {
        $entree = ajouterLivre($createur = User::factory()->create(), ['titre' => 'Titre partagé']);
        $this->actingAs(User::factory()->create())->postJson(api('my-library'), [
            'livre_id' => $entree->livre_id, 'statut' => 'a_lire', 'format' => 'papier',
        ])->assertCreated();

        $this->actingAs($createur)->patchJson(api("books/{$entree->livre_id}"), ['titre' => 'Vandalisme'])->assertForbidden();
        $this->actingAs($createur)->getJson(api("my-library/{$entree->id}"))->assertJsonPath('data.peut_modifier_fiche', false);
        expect($entree->livre->refresh()->titre)->toBe('Titre partagé');
    });

    it('est refusée à un autre utilisateur, permise au super administrateur', function () {
        $livre = ajouterLivre(User::factory()->create())->livre;

        $this->actingAs(User::factory()->create())->patchJson(api("books/{$livre->id}"), ['titre' => 'Non'])->assertForbidden();

        $admin = User::factory()->create();
        $admin->forceFill(['role_plateforme' => RolePlateforme::SuperAdmin])->save();
        $this->actingAs($admin)->patchJson(api("books/{$livre->id}"), ['titre' => 'Corrigé par l’administration'])->assertOk();
    });

    it('refuse un ISBN déjà attribué à une autre fiche', function () {
        ajouterLivre(User::factory()->create(), ['isbn' => '9782070360246']);
        $entree = ajouterLivre($createur = User::factory()->create());

        $this->actingAs($createur)->patchJson(api("books/{$entree->livre_id}"), ['isbn' => '2070360245'])
            ->assertUnprocessable()->assertJsonValidationErrors(['isbn']);
    });
});

describe('Couverture', function () {
    beforeEach(fn () => Storage::fake('public'));

    it('ré-encode l’image en WebP sous un nom aléatoire et remplace l’ancienne', function () {
        $entree = ajouterLivre($createur = User::factory()->create());

        $premiere = $this->actingAs($createur)->post(api("books/{$entree->livre_id}/cover"), [
            'couverture' => UploadedFile::fake()->image('ma photo.jpg', 1200, 1800),
        ], ['Accept' => 'application/json'])->assertOk();

        $chemin = Livre::query()->findOrFail($entree->livre_id)->couverture_chemin;
        expect($chemin)->toMatch('/^couvertures\/[0-9a-f-]{36}\.webp$/')
            ->and($premiere->json('data.couverture_url'))->toEndWith($chemin);
        Storage::disk('public')->assertExists($chemin);

        $dimensions = getimagesizefromstring(Storage::disk('public')->get($chemin));
        expect($dimensions[0])->toBe(600)->and($dimensions[1])->toBe(900)->and($dimensions['mime'])->toBe('image/webp');

        $this->post(api("books/{$entree->livre_id}/cover"), [
            'couverture' => UploadedFile::fake()->image('autre.png', 400, 600),
        ], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($chemin);

        $this->deleteJson(api("books/{$entree->livre_id}/cover"))->assertOk()->assertJsonPath('data.couverture_url', null);
    });

    it('refuse un fichier qui n’est pas une image autorisée', function (UploadedFile $fichier) {
        $entree = ajouterLivre($createur = User::factory()->create());

        $this->actingAs($createur)->post(api("books/{$entree->livre_id}/cover"), ['couverture' => $fichier], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['couverture']);
    })->with([
        'SVG' => fn () => UploadedFile::fake()->createWithContent('c.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        'script déguisé' => fn () => UploadedFile::fake()->createWithContent('c.jpg', '<?php echo "x";'),
        'trop lourde' => fn () => UploadedFile::fake()->image('c.jpg', 800, 1200)->size(3000),
        'trop petite' => fn () => UploadedFile::fake()->image('c.jpg', 50, 50),
    ]);

    it('n’est modifiable que par qui peut modifier la fiche', function () {
        $livre = ajouterLivre(User::factory()->create())->livre;

        $this->actingAs(User::factory()->create())->post(api("books/{$livre->id}/cover"), [
            'couverture' => UploadedFile::fake()->image('c.jpg', 400, 600),
        ], ['Accept' => 'application/json'])->assertForbidden();
    });
});
