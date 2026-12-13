<?php

use App\Models\CarnetLecture;
use App\Models\LivreBibliotheque;
use App\Models\MotVocabulaire;
use App\Models\SeanceLecture;
use App\Models\User;

beforeEach(function () {
    $this->lecteur = User::factory()->create();
    $this->entree = ajouterLivre($this->lecteur, ['titre' => 'Une si longue lettre']);
    $this->livreId = $this->entree->livre_id;
});

function motDe(User $utilisateur, array $donnees = []): array
{
    return test()->actingAs($utilisateur)->postJson(api('vocabulary'), array_merge([
        'mot' => 'opiniâtre',
        'definition' => 'Qui persiste avec ténacité dans une idée ou une action.',
        'nature_grammaticale' => 'adjectif',
    ], $donnees))->assertCreated()->json('data');
}

function seanceSur(LivreBibliotheque $entree): SeanceLecture
{
    $carnet = new CarnetLecture(['titre' => 'Carnet']);
    $carnet->forceFill(['user_id' => $entree->user_id])->save();
    $seance = new SeanceLecture;
    $seance->forceFill([
        'user_id' => $entree->user_id,
        'carnet_lecture_id' => $carnet->id,
        'livre_bibliotheque_id' => $entree->id,
        'date_lecture' => now()->toDateString(),
        'pages_lues' => 10,
        'duree_minutes' => 30,
    ])->save();

    return $seance;
}

function reviser(User $utilisateur, string $motId, array $donnees): array
{
    return test()->actingAs($utilisateur)->postJson(api('vocabulary/review'), array_merge([
        'mot_vocabulaire_id' => $motId,
    ], $donnees))->assertCreated()->json('data');
}

describe('Mon vocabulaire', function () {
    it('enregistre un mot, à revoir tout de suite', function () {
        $mot = motDe($this->lecteur, [
            'mot' => '  opiniâtre ',
            'exemple' => 'Il garda une volonté opiniâtre jusqu’au bout.',
            'synonymes' => [' tenace ', '', 'obstiné'],
            'livre_id' => $this->livreId,
            'page' => 61,
        ]);

        expect($mot)->toMatchArray([
            'mot' => 'opiniâtre',
            'nature_grammaticale' => 'adjectif',
            'synonymes' => ['tenace', 'obstiné'],
            'antonymes' => [],
            'page' => 61,
            'statut' => 'nouveau',
            'niveau_maitrise' => 0,
            'a_revoir' => true,
        ])->and($mot['livre']['titre'])->toBe('Une si longue lettre');
        expect(MotVocabulaire::find($mot['id'])->mot_normalise)->toBe('opiniatre');
    });

    it('valide les données', function (array $donnees, array $erreurs) {
        motDe($this->lecteur);

        $this->actingAs($this->lecteur)->postJson(api('vocabulary'), array_merge([
            'mot' => 'viatique', 'definition' => 'Ce qui soutient.', 'nature_grammaticale' => 'nom',
        ], $donnees))->assertUnprocessable()->assertJsonValidationErrors($erreurs);
    })->with([
        'doublon à l’accent près' => [['mot' => 'OPINIATRE'], ['mot']],
        'chiffres' => [['mot' => 'mot2'], ['mot']],
        'nature inconnue' => [['nature_grammaticale' => 'verbal'], ['nature_grammaticale']],
        'sans définition' => [['definition' => ''], ['definition']],
        'exemple trop long' => [['exemple' => str_repeat('a', 501)], ['exemple']],
        'synonymes en double' => [['synonymes' => ['tenace', 'Tenace']], ['synonymes.1']],
    ]);

    it('accepte un mot supprimé puis ajouté de nouveau', function () {
        $mot = motDe($this->lecteur);
        $this->deleteJson(api("vocabulary/{$mot['id']}"))->assertNoContent();

        motDe($this->lecteur);
    });

    it('refuse un livre absent de ma bibliothèque', function () {
        $autre = ajouterLivre(User::factory()->create(), ['titre' => 'Autre']);

        $this->actingAs($this->lecteur)->postJson(api('vocabulary'), [
            'mot' => 'viatique', 'definition' => 'Ce qui soutient.', 'nature_grammaticale' => 'nom', 'livre_id' => $autre->livre_id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['livre_id']);
    });

    it('recherche, filtre et compte', function () {
        motDe($this->lecteur);
        motDe($this->lecteur, ['mot' => 'atermoiement', 'nature_grammaticale' => 'nom', 'definition' => 'Action de remettre à plus tard.']);
        $immuable = motDe($this->lecteur, ['mot' => 'Immuable', 'definition' => 'Qui ne change pas.']);
        MotVocabulaire::whereKey($immuable['id'])->update(['statut' => 'maitrise', 'prochaine_revision_le' => now()->addMonth()]);

        $reponse = $this->getJson(api('vocabulary'))->assertOk()
            ->assertJsonPath('compteurs', ['tous' => 3, 'nouveau' => 2, 'en_apprentissage' => 0, 'maitrise' => 1, 'a_revoir' => 2])
            ->assertJsonPath('lettres', ['a', 'i', 'o']);
        expect(array_column($reponse->json('data'), 'mot'))->toBe(['atermoiement', 'Immuable', 'opiniâtre']);

        expect(array_column($this->getJson(api('vocabulary?q=OPINIATRE'))->json('data'), 'mot'))->toBe(['opiniâtre']);
        expect(array_column($this->getJson(api('vocabulary?q=plus tard'))->json('data'), 'mot'))->toBe(['atermoiement']);
        expect(array_column($this->getJson(api('vocabulary?statut=maitrise'))->json('data'), 'mot'))->toBe(['Immuable']);
        expect(array_column($this->getJson(api('vocabulary?lettre=i'))->json('data'), 'mot'))->toBe(['Immuable']);
        $this->getJson(api('vocabulary?a_revoir=1'))->assertJsonCount(2, 'data');
    });

    it('rattache plusieurs mots à une même séance', function () {
        $seance = seanceSur($this->entree);

        $premier = motDe($this->lecteur, ['seance_ids' => [$seance->id]]);
        motDe($this->lecteur, ['mot' => 'viatique', 'nature_grammaticale' => 'nom', 'seance_ids' => [$seance->id]]);

        // Le livre d'origine est déduit de la séance.
        expect($premier['livre']['id'])->toBe($this->livreId)
            ->and($premier['seances'][0]['id'])->toBe($seance->id);
        $this->getJson(api("vocabulary?seance={$seance->id}"))->assertJsonCount(2, 'data');
    });

    it('refuse une séance d’un autre livre ou d’un autre lecteur', function () {
        $autreLivre = ajouterLivre($this->lecteur, ['titre' => 'Climbié']);
        $etrangere = seanceSur(ajouterLivre(User::factory()->create(), ['titre' => 'Autre']));

        $this->actingAs($this->lecteur)->postJson(api('vocabulary'), [
            'mot' => 'palabre', 'definition' => 'Longue discussion.', 'nature_grammaticale' => 'nom',
            'livre_id' => $this->livreId, 'seance_ids' => [seanceSur($autreLivre)->id],
        ])->assertUnprocessable()->assertJsonPath('errors.seance_ids.0', 'Les séances doivent porter sur le livre d’origine du mot.');

        $this->postJson(api('vocabulary'), [
            'mot' => 'palabre', 'definition' => 'Longue discussion.', 'nature_grammaticale' => 'nom',
            'seance_ids' => [$etrangere->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['seance_ids.0']);
    });

    it('modifie un mot et détache les séances d’un autre livre', function () {
        $mot = motDe($this->lecteur, ['seance_ids' => [seanceSur($this->entree)->id]]);
        $autreLivre = ajouterLivre($this->lecteur, ['titre' => 'Climbié']);

        $this->patchJson(api("vocabulary/{$mot['id']}"), ['livre_id' => $autreLivre->livre_id, 'definition' => 'Tenace.'])
            ->assertOk()
            ->assertJsonPath('data.livre.titre', 'Climbié')
            ->assertJsonPath('data.definition', 'Tenace.')
            ->assertJsonPath('data.seances', []);
    });

    it('garde le livre d’origine retiré de la bibliothèque', function () {
        $mot = motDe($this->lecteur, ['livre_id' => $this->livreId]);
        $this->deleteJson(api("my-library/{$this->entree->id}"))->assertNoContent();

        $this->patchJson(api("vocabulary/{$mot['id']}"), ['livre_id' => $this->livreId, 'page' => 12])
            ->assertOk()->assertJsonPath('data.livre.titre', 'Une si longue lettre')
            ->assertJsonPath('data.livre.couverture_url', null);
    });

    it('cache le vocabulaire des autres lecteurs', function () {
        $mot = motDe(User::factory()->create());

        $this->actingAs($this->lecteur);
        $this->getJson(api("vocabulary/{$mot['id']}"))->assertNotFound();
        $this->patchJson(api("vocabulary/{$mot['id']}"), ['definition' => 'x'])->assertNotFound();
        $this->deleteJson(api("vocabulary/{$mot['id']}"))->assertNotFound();
        $this->getJson(api('vocabulary'))->assertJsonCount(0, 'data');
        $this->postJson(api('vocabulary/review'), [
            'mot_vocabulaire_id' => $mot['id'], 'type_exercice' => 'carte_memoire', 'qualite' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mot_vocabulaire_id']);
    });
});

describe('Révision espacée', function () {
    it('planifie selon la réponse', function () {
        $mot = motDe($this->lecteur);

        $resultat = reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 4]);
        expect($resultat)->toMatchArray(['reussie' => true, 'niveau_avant' => 0, 'niveau_apres' => 1])
            ->and($resultat['mot']['statut'])->toBe('en_apprentissage')
            ->and($resultat['mot']['a_revoir'])->toBeFalse();
        expect(MotVocabulaire::find($mot['id']))
            ->intervalle_jours->toBe(1)
            ->prochaine_revision_le->toDateString()->toBe(now()->addDay()->toDateString());

        $this->travel(1)->days();
        reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 4]);
        expect(MotVocabulaire::find($mot['id'])->intervalle_jours)->toBe(3);

        // Un échec : le mot revient dans dix minutes, un niveau plus bas.
        $echec = reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 1]);
        expect($echec)->toMatchArray(['reussie' => false, 'niveau_avant' => 2, 'niveau_apres' => 1]);
        expect(MotVocabulaire::find($mot['id']))
            ->intervalle_jours->toBe(0)
            ->prochaine_revision_le->toBeBetween(now()->addMinutes(9), now()->addMinutes(11));
    });

    it('marque un mot maîtrisé au niveau 5, puis le rétrograde s’il est oublié', function () {
        $mot = motDe($this->lecteur);

        foreach (range(1, 5) as $_) {
            $resultat = reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 5]);
            $this->travel(60)->days();
        }
        expect($resultat['mot']['statut'])->toBe('maitrise')
            ->and($resultat['mot']['maitrise_le'])->not->toBeNull();

        $oubli = reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 0]);
        expect($oubli['mot'])->toMatchArray(['statut' => 'en_apprentissage', 'maitrise_le' => null, 'niveau_maitrise' => 4]);
    });

    it('prépare des QCM sans révéler la réponse', function () {
        $mot = motDe($this->lecteur);

        // Moins de quatre mots : le QCM devient une carte mémoire.
        $this->getJson(api('vocabulary/review/next?type=qcm_definition'))
            ->assertOk()->assertJsonPath('data.0.type_exercice', 'carte_memoire')->assertJsonPath('meta.a_revoir', 1);

        foreach (['viatique', 'palabre', 'immuable'] as $autre) {
            motDe($this->lecteur, ['mot' => $autre, 'definition' => "Définition de {$autre}."]);
        }
        $exercice = collect($this->getJson(api('vocabulary/review/next?type=qcm_definition'))->json('data'))
            ->firstWhere('mot_vocabulaire_id', $mot['id']);

        expect($exercice['type_exercice'])->toBe('qcm_definition')
            ->and($exercice['question'])->toBe(['mot' => 'opiniâtre'])
            ->and($exercice['choix'])->toHaveCount(4)
            ->and(array_column($exercice['choix'], 'id'))->toContain($mot['id'])
            ->and($exercice)->not->toHaveKey('verso');

        $faux = collect($exercice['choix'])->firstWhere('id', '!==', $mot['id']);
        expect(reviser($this->lecteur, $mot['id'], ['type_exercice' => 'qcm_definition', 'reponse' => $faux['id']]))
            ->toMatchArray(['reussie' => false, 'qualite' => 1]);
        expect(reviser($this->lecteur, $mot['id'], ['type_exercice' => 'qcm_definition', 'reponse' => $mot['id']]))
            ->toMatchArray(['reussie' => true, 'qualite' => 4]);
    });

    it('corrige une saisie à l’accent près', function () {
        $mot = motDe($this->lecteur);

        $exercice = $this->getJson(api('vocabulary/review/next?type=saisie_mot'))->json('data.0');
        expect($exercice['question'])->toBe([
            'definition' => 'Qui persiste avec ténacité dans une idée ou une action.',
            'indice' => ['premiere_lettre' => 'o', 'longueur' => 9],
        ]);

        expect(reviser($this->lecteur, $mot['id'], ['type_exercice' => 'saisie_mot', 'reponse' => ' Opiniâtre ']))->toMatchArray(['qualite' => 5]);
        expect(reviser($this->lecteur, $mot['id'], ['type_exercice' => 'saisie_mot', 'reponse' => 'opiniatre']))->toMatchArray(['qualite' => 4, 'reussie' => true]);
        $erreur = reviser($this->lecteur, $mot['id'], ['type_exercice' => 'saisie_mot', 'reponse' => 'obstiné']);
        expect($erreur)->toMatchArray(['qualite' => 1, 'reussie' => false])
            ->and($erreur['bonne_reponse']['mot'])->toBe('opiniâtre');
    });

    it('masque le mot dans la phrase à compléter', function () {
        motDe($this->lecteur, ['mot' => 'atermoiement', 'nature_grammaticale' => 'nom', 'definition' => 'Délai.',
            'exemple' => 'Après tant d’atermoiements, elle écrivit enfin.']);
        motDe($this->lecteur, ['mot' => 'viatique', 'nature_grammaticale' => 'nom', 'definition' => 'Soutien.']);

        $exercices = collect($this->getJson(api('vocabulary/review/next?type=phrase_a_completer'))->json('data'))
            ->keyBy('mot_vocabulaire_id');
        $avecExemple = $exercices->firstWhere('type_exercice', 'phrase_a_completer');

        expect($avecExemple['question']['phrase'])->toBe('Après tant d’_____, elle écrivit enfin.');
        // Sans exemple : repli sur la saisie du mot.
        expect($exercices->pluck('type_exercice')->sort()->values()->all())->toBe(['phrase_a_completer', 'saisie_mot']);
    });

    it('exige une auto-évaluation pour la carte, une réponse sinon', function () {
        $mot = motDe($this->lecteur);

        $this->postJson(api('vocabulary/review'), ['mot_vocabulaire_id' => $mot['id'], 'type_exercice' => 'carte_memoire'])
            ->assertUnprocessable()->assertJsonValidationErrors(['qualite']);
        $this->postJson(api('vocabulary/review'), ['mot_vocabulaire_id' => $mot['id'], 'type_exercice' => 'saisie_mot', 'qualite' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors(['reponse', 'qualite']);
    });

    it('garde l’historique et les mots appris', function () {
        $mot = motDe($this->lecteur);
        reviser($this->lecteur, $mot['id'], ['type_exercice' => 'carte_memoire', 'qualite' => 4]);
        reviser($this->lecteur, $mot['id'], ['type_exercice' => 'saisie_mot', 'reponse' => 'tenace']);
        $this->deleteJson(api("vocabulary/{$mot['id']}"))->assertNoContent();

        $this->getJson(api('vocabulary/history'))->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type_exercice', 'saisie_mot')
            ->assertJsonPath('data.0.mot.supprime', true)
            ->assertJsonPath('resume.revisions_7_jours', 2)
            ->assertJsonPath('resume.reussies_7_jours', 1);
        $this->getJson(api('my-summary'))->assertJsonPath('data.vocabulaire', ['total' => 0, 'maitrises' => 0, 'a_revoir' => 0]);
    });
});
