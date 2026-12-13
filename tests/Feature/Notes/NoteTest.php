<?php

use App\Models\CategorieNote;
use App\Models\Citation;
use App\Models\NoteLecture;
use App\Models\User;

beforeEach(function () {
    $this->lecteur = User::factory()->create();
    $this->entree = ajouterLivre($this->lecteur, [
        'titre' => 'Une si longue lettre',
        'nombre_pages' => 165,
        'auteurs' => [['nom' => 'Mariama Bâ', 'role' => 'auteur'], ['nom' => 'Jean Traducteur', 'role' => 'traducteur']],
    ]);
    $this->livreId = $this->entree->livre_id;
});

function noteDe(User $utilisateur, string $livreId, array $donnees = []): array
{
    return test()->actingAs($utilisateur)->postJson(api('reading-notes'), array_merge([
        'livre_id' => $livreId,
        'type' => 'idee_principale',
        'contenu' => 'La lettre permet de dire ce qu’on tait.',
    ], $donnees))->assertCreated()->json('data');
}

describe('Mes notes', function () {
    it('crée une note privée par défaut', function () {
        $note = noteDe($this->lecteur, $this->livreId, ['titre' => 'La forme épistolaire', 'page' => 24]);

        expect($note)->toMatchArray([
            'type' => 'idee_principale',
            'titre' => 'La forme épistolaire',
            'page' => 24,
            'visibilite' => 'privee',
            'communaute' => null,
            'partagee_le' => null,
            'est_auteur' => true,
            'categorie' => null,
        ])->and($note['livre']['titre'])->toBe('Une si longue lettre');
    });

    it('valide les données', function (array $donnees, array $erreurs) {
        $this->actingAs($this->lecteur)->postJson(api('reading-notes'), array_merge([
            'livre_id' => $this->livreId, 'type' => 'reflexion', 'contenu' => 'Texte',
        ], $donnees))->assertUnprocessable()->assertJsonValidationErrors($erreurs);
    })->with([
        'type inconnu' => [['type' => 'poeme'], ['type']],
        'sans contenu' => [['contenu' => ''], ['contenu']],
        'contenu trop long' => [['contenu' => str_repeat('a', 20001)], ['contenu']],
        'visibilité inconnue' => [['visibilite' => 'secrete'], ['visibilite']],
        'communauté sans partage' => [['visibilite' => 'privee', 'communaute_id' => '01a25a1a-f7c4-7035-a01d-bf3736877468'], ['communaute_id']],
        'partage sans communauté' => [['visibilite' => 'communaute'], ['communaute_id']],
    ]);

    it('refuse un livre absent de ma bibliothèque', function () {
        $autre = ajouterLivre(User::factory()->create(), ['titre' => 'Autre']);

        $this->actingAs($this->lecteur)->postJson(api('reading-notes'), [
            'livre_id' => $autre->livre_id, 'type' => 'reflexion', 'contenu' => 'Texte',
        ])->assertUnprocessable()->assertJsonPath('errors.livre_id.0', 'Ce livre ne fait pas partie de votre bibliothèque.');
    });

    it('recherche et filtre', function () {
        $categorie = $this->actingAs($this->lecteur)->postJson(api('note-categories'), ['nom' => 'Club'])->json('data.id');
        noteDe($this->lecteur, $this->livreId, ['type' => 'question', 'contenu' => 'Jusqu’où va la fidélité ?', 'categorie_note_id' => $categorie]);
        noteDe($this->lecteur, $this->livreId, ['type' => 'critique', 'contenu' => 'Une fin abrupte.']);
        $autreLivre = ajouterLivre($this->lecteur, ['titre' => 'L’Aventure ambiguë']);
        noteDe($this->lecteur, $autreLivre->livre_id, ['type' => 'reflexion', 'contenu' => 'Samba Diallo et l’école.']);

        $this->getJson(api('reading-notes'))->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 3);
        $this->getJson(api('reading-notes?q=fidélité'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'question');
        $this->getJson(api('reading-notes?q=aventure'))->assertJsonCount(1, 'data');
        $this->getJson(api('reading-notes?type=critique'))->assertJsonCount(1, 'data');
        $this->getJson(api("reading-notes?categorie={$categorie}"))->assertJsonCount(1, 'data')->assertJsonPath('data.0.categorie.nom', 'Club');
        $this->getJson(api('reading-notes?categorie=aucune'))->assertJsonCount(2, 'data');
        $this->getJson(api("reading-notes?livre={$this->livreId}"))->assertJsonCount(2, 'data');
        $this->getJson(api("my-library/{$this->entree->id}"))->assertJsonPath('data.nombre_notes', 2)->assertJsonPath('data.nombre_citations', 0);
        $this->getJson(api('reading-notes?q=%25'))->assertJsonCount(0, 'data');
    });

    it('modifie puis supprime une note', function () {
        $note = noteDe($this->lecteur, $this->livreId);

        $this->patchJson(api("reading-notes/{$note['id']}"), ['contenu' => '**Gras** et _italique_', 'type' => 'reflexion'])
            ->assertOk()->assertJsonPath('data.contenu', '**Gras** et _italique_')->assertJsonPath('data.type', 'reflexion');
        $this->patchJson(api("reading-notes/{$note['id']}"), ['livre_id' => $this->livreId])->assertUnprocessable();
        $this->deleteJson(api("reading-notes/{$note['id']}"))->assertNoContent();

        $this->getJson(api("reading-notes/{$note['id']}"))->assertNotFound();
        expect(NoteLecture::withTrashed()->count())->toBe(1);
    });

    it('rattache une note à une séance du même livre', function () {
        $carnet = $this->actingAs($this->lecteur)->postJson(api('notebooks'), ['titre' => 'Carnet'])->json('data.id');
        $seance = $this->postJson(api("notebooks/{$carnet}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(), 'pages_lues' => 10, 'duree_minutes' => 20,
        ])->json('data.id');

        $note = noteDe($this->lecteur, $this->livreId, ['seance_lecture_id' => $seance]);
        expect($note['seance']['id'])->toBe($seance);
        $this->getJson(api("reading-notes?seance={$seance}"))->assertJsonCount(1, 'data');

        $autre = ajouterLivre($this->lecteur, ['titre' => 'Autre']);
        $this->postJson(api('reading-notes'), [
            'livre_id' => $autre->livre_id, 'type' => 'reflexion', 'contenu' => 'X', 'seance_lecture_id' => $seance,
        ])->assertUnprocessable()->assertJsonValidationErrors(['seance_lecture_id']);

        // Supprimer la séance conserve la note.
        $this->deleteJson(api("reading-sessions/{$seance}"))->assertNoContent();
        $this->getJson(api("reading-notes/{$note['id']}"))->assertOk()->assertJsonPath('data.seance', null);
    });

    it('conserve les notes quand le livre quitte la bibliothèque', function () {
        noteDe($this->lecteur, $this->livreId);
        $this->deleteJson(api("my-library/{$this->entree->id}"))->assertNoContent();

        $this->getJson(api('reading-notes'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.livre.titre', 'Une si longue lettre');
    });

    it('exige une adresse e-mail vérifiée pour écrire', function () {
        $this->actingAs(User::factory()->unverified()->create())->postJson(api('reading-notes'), [])->assertForbidden();
    });
});

describe('Catégories de notes', function () {
    it('gère ses catégories, sans doublon, et garde les notes d’une catégorie supprimée', function () {
        $this->actingAs($this->lecteur);
        $id = $this->postJson(api('note-categories'), ['nom' => '  Club   du jeudi ', 'couleur' => '#7E3B28'])
            ->assertCreated()->assertJsonPath('data.nom', 'Club du jeudi')->json('data.id');
        $this->postJson(api('note-categories'), ['nom' => 'club du JEUDI'])->assertUnprocessable()->assertJsonValidationErrors(['nom']);
        $note = noteDe($this->lecteur, $this->livreId, ['categorie_note_id' => $id]);

        $this->getJson(api('note-categories'))->assertJsonPath('data.0.nombre_notes', 1);
        $this->patchJson(api("note-categories/{$id}"), ['nom' => 'Club du jeudi'])->assertOk();
        $this->deleteJson(api("note-categories/{$id}"))->assertNoContent();

        $this->getJson(api("reading-notes/{$note['id']}"))->assertJsonPath('data.categorie', null);
    });

    it('n’utilise ni ne modifie la catégorie d’un autre', function () {
        $sienne = new CategorieNote(['nom' => 'Privée']);
        $sienne->forceFill(['user_id' => User::factory()->create()->id])->save();

        $this->actingAs($this->lecteur);
        $this->postJson(api('reading-notes'), [
            'livre_id' => $this->livreId, 'type' => 'reflexion', 'contenu' => 'X', 'categorie_note_id' => $sienne->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['categorie_note_id']);
        $this->patchJson(api("note-categories/{$sienne->id}"), ['nom' => 'Volée'])->assertNotFound();
        $this->deleteJson(api("note-categories/{$sienne->id}"))->assertNotFound();
        expect($sienne->refresh()->nom)->toBe('Privée');
    });
});

describe('Citations', function () {
    it('attribue la citation aux auteurs du livre par défaut', function () {
        $this->actingAs($this->lecteur)->postJson(api('quotes'), [
            'livre_id' => $this->livreId, 'texte' => 'Le bonheur n’est pas une chose qui s’attend.', 'page' => 12,
        ])->assertCreated()
            ->assertJsonPath('data.attribution', 'Mariama Bâ')
            ->assertJsonPath('data.visibilite', 'privee');

        $this->postJson(api('quotes'), [
            'livre_id' => $this->livreId, 'texte' => 'Autre extrait.', 'attribution' => 'Ramatoulaye',
        ])->assertCreated()->assertJsonPath('data.attribution', 'Ramatoulaye');
    });

    it('limite une citation à 600 caractères', function () {
        $this->actingAs($this->lecteur)->postJson(api('quotes'), [
            'livre_id' => $this->livreId, 'texte' => str_repeat('a', 601),
        ])->assertUnprocessable()->assertJsonPath('errors.texte.0', 'Une citation se limite à 600 caractères : gardez un extrait court, pas un passage entier.');
    });

    it('exige une attribution si le livre n’a pas d’auteur', function () {
        $sansAuteur = ajouterLivre($this->lecteur, ['titre' => 'Anonyme', 'auteurs' => []]);

        $this->actingAs($this->lecteur)->postJson(api('quotes'), [
            'livre_id' => $sansAuteur->livre_id, 'texte' => 'Extrait.',
        ])->assertUnprocessable()->assertJsonValidationErrors(['attribution']);
    });

    it('recherche dans le texte et le commentaire', function () {
        $this->actingAs($this->lecteur);
        foreach (['La lettre est un refuge.', 'Rien ne dure.'] as $texte) {
            $this->postJson(api('quotes'), ['livre_id' => $this->livreId, 'texte' => $texte, 'commentaire' => 'Très juste'])->assertCreated();
        }

        $this->getJson(api('quotes?q=refuge'))->assertJsonCount(1, 'data');
        $this->getJson(api('quotes?q=juste'))->assertJsonCount(2, 'data');
    });
});

describe('Partage et visibilité', function () {
    beforeEach(function () {
        $this->communaute = creerCommunaute($this->lecteur);
        $this->membre = ajouterMembre($this->communaute)->utilisateur;
    });

    it('partage une note avec une communauté et la rend lisible par ses membres', function () {
        $note = noteDe($this->lecteur, $this->livreId, ['visibilite' => 'communaute', 'communaute_id' => $this->communaute->id]);
        expect($note['partagee_le'])->not->toBeNull()
            ->and($note['communaute']['slug'])->toBe($this->communaute->slug);

        $this->actingAs($this->membre);
        $this->getJson(api("reading-notes/{$note['id']}"))->assertOk()
            ->assertJsonPath('data.est_auteur', false)
            ->assertJsonPath('data.auteur.id', $this->lecteur->id)
            ->assertJsonMissingPath('data.categorie')
            ->assertJsonMissingPath('data.seance');
        $this->getJson(api("communities/{$this->communaute->slug}/notes"))->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson(api("reading-notes/{$note['id']}"), ['contenu' => 'Modifié'])->assertNotFound();
        $this->deleteJson(api("reading-notes/{$note['id']}"))->assertNotFound();

        $this->actingAs(User::factory()->create())->getJson(api("reading-notes/{$note['id']}"))->assertNotFound();
    });

    it('rend une citation publique, lisible par tout utilisateur connecté', function () {
        $citation = $this->actingAs($this->lecteur)->postJson(api('quotes'), [
            'livre_id' => $this->livreId, 'texte' => 'Extrait court.', 'visibilite' => 'publique',
        ])->assertCreated()->json('data');

        $this->actingAs(User::factory()->create())->getJson(api("quotes/{$citation['id']}"))->assertOk();
        $this->getJson(api("communities/{$this->communaute->slug}/quotes"))->assertNotFound();

        $this->actingAs($this->lecteur)->patchJson(api("quotes/{$citation['id']}"), ['visibilite' => 'privee'])
            ->assertOk()->assertJsonPath('data.partagee_le', null);
        $this->actingAs(User::factory()->create())->getJson(api("quotes/{$citation['id']}"))->assertNotFound();
    });

    it('refuse de partager avec une communauté dont on n’est pas membre', function () {
        $etrangere = creerCommunaute();

        $this->actingAs($this->lecteur)->postJson(api('reading-notes'), [
            'livre_id' => $this->livreId, 'type' => 'reflexion', 'contenu' => 'X',
            'visibilite' => 'communaute', 'communaute_id' => $etrangere->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['communaute_id']);
    });

    it('rend privés notes et citations partagées quand l’auteur quitte la communauté', function () {
        $livreMembre = ajouterLivre($this->membre, ['titre' => 'Climbié']);
        $note = noteDe($this->membre, $livreMembre->livre_id, ['visibilite' => 'communaute', 'communaute_id' => $this->communaute->id]);
        $publique = noteDe($this->membre, $livreMembre->livre_id, ['visibilite' => 'publique']);
        $this->postJson(api('quotes'), [
            'livre_id' => $livreMembre->livre_id, 'texte' => 'Extrait.', 'attribution' => 'Bernard Dadié',
            'visibilite' => 'communaute', 'communaute_id' => $this->communaute->id,
        ])->assertCreated();

        $this->postJson(api("communities/{$this->communaute->slug}/leave"))->assertNoContent();

        expect(NoteLecture::query()->find($note['id'])?->visibilite->value)->toBe('privee')
            ->and(NoteLecture::query()->find($publique['id'])?->visibilite->value)->toBe('publique')
            ->and(Citation::query()->where('visibilite', 'communaute')->count())->toBe(0);
        $this->actingAs($this->lecteur)->getJson(api("communities/{$this->communaute->slug}/notes"))->assertJsonCount(0, 'data');
    });
});

describe('Isolation des notes', function () {
    it('ne laisse personne lire ni modifier une note privée, pas même le super administrateur', function () {
        $note = noteDe($this->lecteur, $this->livreId, ['contenu' => 'Secret']);
        $citation = $this->postJson(api('quotes'), ['livre_id' => $this->livreId, 'texte' => 'Secret'])->json('data.id');

        foreach ([User::factory()->create(), User::factory()->superAdmin()->create()] as $autre) {
            $this->actingAs($autre);
            $this->getJson(api("reading-notes/{$note['id']}"))->assertNotFound();
            $this->patchJson(api("reading-notes/{$note['id']}"), ['contenu' => 'Volé'])->assertNotFound();
            $this->deleteJson(api("reading-notes/{$note['id']}"))->assertNotFound();
            $this->getJson(api("quotes/{$citation}"))->assertNotFound();
            $this->getJson(api('reading-notes'))->assertJsonCount(0, 'data');
            $this->getJson(api("reading-notes?livre={$this->livreId}"))->assertJsonCount(0, 'data');
            $this->getJson(api('quotes'))->assertJsonCount(0, 'data');
            $this->getJson(api('note-categories'))->assertJsonCount(0, 'data');
        }

        expect(NoteLecture::query()->find($note['id'])?->contenu)->toBe('Secret');
    });

    it('ignore un user_id injecté', function () {
        $autre = User::factory()->create();
        $note = noteDe($this->lecteur, $this->livreId, ['user_id' => $autre->id]);

        expect(NoteLecture::query()->find($note['id'])?->user_id)->toBe($this->lecteur->id);
    });
});
