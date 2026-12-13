<?php

use App\Enums\StatutLecture;
use App\Models\CarnetLecture;
use App\Models\LivreBibliotheque;
use App\Models\SeanceLecture;
use App\Models\User;

beforeEach(function () {
    // Mercredi : la semaine va du lundi 7 au dimanche 13 décembre.
    $this->travelTo('2026-12-09 10:00:00');
    $this->lecteur = User::factory()->create();
    $this->entree = ajouterLivre($this->lecteur, ['titre' => 'Allah n’est pas obligé']);
});

function seanceObjectif(LivreBibliotheque $entree, string $date, int $pages = 10, int $minutes = 30): SeanceLecture
{
    $carnet = CarnetLecture::query()->where('user_id', $entree->user_id)->first();
    if ($carnet === null) {
        $carnet = new CarnetLecture(['titre' => 'Carnet']);
        $carnet->forceFill(['user_id' => $entree->user_id])->save();
    }
    $seance = new SeanceLecture;
    $seance->forceFill([
        'user_id' => $entree->user_id,
        'carnet_lecture_id' => $carnet->id,
        'livre_bibliotheque_id' => $entree->id,
        'date_lecture' => $date,
        'pages_lues' => $pages,
        'duree_minutes' => $minutes,
    ])->save();

    return $seance;
}

function objectif(User $utilisateur, array $donnees): array
{
    return test()->actingAs($utilisateur)->postJson(api('goals'), $donnees)->assertCreated()->json('data');
}

function terminer(LivreBibliotheque $entree, string $date): void
{
    $entree->forceFill(['statut' => StatutLecture::Termine, 'termine_le' => $date])->save();
}

describe('Mes objectifs', function () {
    it('mesure la semaine en cours à partir des séances réelles', function () {
        seanceObjectif($this->entree, '2026-12-06', pages: 50); // semaine précédente
        seanceObjectif($this->entree, '2026-12-07', pages: 20);
        seanceObjectif($this->entree, '2026-12-09', pages: 30);

        $objectif = objectif($this->lecteur, ['type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 100]);

        expect($objectif)->toMatchArray([
            'type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 100,
            'date_debut' => '2026-12-09', 'actif' => true, 'termine' => false,
        ])->and($objectif['courante'])->toMatchArray([
            'debut' => '2026-12-07', 'fin' => '2026-12-13',
            'valeur' => 50, 'cible' => 100, 'pourcentage' => 50, 'atteint' => false,
            'reste' => 50, 'jours_restants' => 4, 'attendu' => 43,
        ]);
    });

    it('date la réussite au moment où une séance fait franchir la cible', function () {
        objectif($this->lecteur, ['type' => 'minutes', 'periode' => 'jour', 'valeur_cible' => 30]);
        seanceObjectif($this->entree, '2026-12-09', minutes: 20);

        $this->travelTo('2026-12-09 18:30:00');
        seanceObjectif($this->entree, '2026-12-09', minutes: 15);

        $this->travelTo('2026-12-09 21:00:00');
        $courante = $this->actingAs($this->lecteur)->getJson(api('goals'))->assertOk()->json('data.0.courante');

        expect($courante)->toMatchArray(['valeur' => 35, 'atteint' => true, 'pourcentage' => 100, 'reste' => 0])
            ->and($courante['atteint_le'])->toStartWith('2026-12-09T18:30:00');
    });

    it('compte les livres terminés dans le mois et les mots ajoutés', function () {
        $autre = ajouterLivre($this->lecteur, ['titre' => 'Climbié']);
        $ancien = ajouterLivre($this->lecteur, ['titre' => 'Les Bouts de bois de Dieu']);
        terminer($this->entree, '2026-12-02');
        terminer($autre, '2026-12-08');
        terminer($ancien, '2026-11-28');
        objectif($this->lecteur, ['type' => 'livres', 'periode' => 'mois', 'valeur_cible' => 2]);
        objectif($this->lecteur, ['type' => 'mots', 'periode' => 'semaine', 'valeur_cible' => 5]);

        foreach (['opiniâtre', 'griot'] as $mot) {
            $this->actingAs($this->lecteur)->postJson(api('vocabulary'), [
                'mot' => $mot, 'definition' => 'Une définition.', 'nature_grammaticale' => 'nom',
            ])->assertCreated();
        }

        $objectifs = collect($this->actingAs($this->lecteur)->getJson(api('goals'))->json('data'))->keyBy('type');

        expect($objectifs['livres']['courante'])->toMatchArray(['valeur' => 2, 'atteint' => true])
            ->and($objectifs['mots']['courante'])->toMatchArray(['valeur' => 2, 'atteint' => false]);
    });

    it('garde un historique juste, avec la cible de chaque période', function () {
        $this->travelTo('2026-11-25 09:00:00');
        $objectif = objectif($this->lecteur, ['type' => 'seances', 'periode' => 'semaine', 'valeur_cible' => 2]);
        seanceObjectif($this->entree, '2026-11-24');
        seanceObjectif($this->entree, '2026-11-26');

        $this->travelTo('2026-12-09 10:00:00');
        seanceObjectif($this->entree, '2026-12-08');
        $this->actingAs($this->lecteur)->patchJson(api("goals/{$objectif['id']}"), ['valeur_cible' => 3])->assertOk();

        $detail = $this->actingAs($this->lecteur)->getJson(api("goals/{$objectif['id']}"))->assertOk()->json('data');

        expect($detail['courante'])->toMatchArray(['debut' => '2026-12-07', 'valeur' => 1, 'cible' => 3])
            ->and(collect($detail['historique'])->map(fn ($p) => [$p['debut'], $p['valeur'], $p['cible'], $p['atteint']])->all())
            ->toBe([
                ['2026-12-07', 1, 3, false],
                ['2026-11-30', 0, 3, false],
                ['2026-11-23', 2, 2, true],
            ]);
    });

    it('n’autorise qu’un objectif actif par type et par période', function () {
        $premier = objectif($this->lecteur, ['type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 100]);

        $this->actingAs($this->lecteur)->postJson(api('goals'), ['type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 50])
            ->assertUnprocessable()->assertJsonValidationErrors(['type']);
        objectif($this->lecteur, ['type' => 'pages', 'periode' => 'mois', 'valeur_cible' => 400]);

        $this->actingAs($this->lecteur)->patchJson(api("goals/{$premier['id']}"), ['actif' => false])
            ->assertOk()->assertJsonPath('data.actif', false);
        objectif($this->lecteur, ['type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 50]);

        $this->actingAs($this->lecteur)->patchJson(api("goals/{$premier['id']}"), ['actif' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['actif']);
    });

    it('valide les données', function (string $methode, array $donnees, array $erreurs) {
        $existant = objectif($this->lecteur, ['type' => 'livres', 'periode' => 'annee', 'valeur_cible' => 20]);
        $url = $methode === 'post' ? api('goals') : api("goals/{$existant['id']}");

        $this->actingAs($this->lecteur)->json($methode, $url, $donnees)
            ->assertUnprocessable()->assertJsonValidationErrors($erreurs);
    })->with([
        'type inconnu' => ['post', ['type' => 'chapitres', 'periode' => 'jour', 'valeur_cible' => 1], ['type']],
        'cible nulle' => ['post', ['type' => 'pages', 'periode' => 'jour', 'valeur_cible' => 0], ['valeur_cible']],
        'période manquante' => ['post', ['type' => 'pages', 'valeur_cible' => 10], ['periode']],
        'fin passée' => ['post', ['type' => 'pages', 'periode' => 'jour', 'valeur_cible' => 10, 'date_fin' => '2026-12-01'], ['date_fin']],
        'type figé' => ['patch', ['type' => 'pages'], ['type']],
    ]);

    it('arrête de compter après la date de fin', function () {
        $objectif = objectif($this->lecteur, ['type' => 'pages', 'periode' => 'semaine', 'valeur_cible' => 40, 'date_fin' => '2026-12-13']);
        seanceObjectif($this->entree, '2026-12-10', pages: 45);

        $this->travelTo('2026-12-20 10:00:00');
        seanceObjectif($this->entree, '2026-12-19', pages: 99);
        $donnees = $this->actingAs($this->lecteur)->getJson(api("goals/{$objectif['id']}"))->json('data');

        expect($donnees['termine'])->toBeTrue()
            ->and($donnees['courante'])->toMatchArray(['debut' => '2026-12-07', 'valeur' => 45, 'atteint' => true, 'jours_restants' => 0])
            ->and($donnees['historique'])->toHaveCount(1);
    });

    it('cache les objectifs des autres lecteurs', function () {
        $objectif = objectif($this->lecteur, ['type' => 'pages', 'periode' => 'jour', 'valeur_cible' => 10]);
        $curieux = User::factory()->create();

        $this->actingAs($curieux)->getJson(api('goals'))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($curieux)->getJson(api("goals/{$objectif['id']}"))->assertNotFound();
        $this->actingAs($curieux)->patchJson(api("goals/{$objectif['id']}"), ['valeur_cible' => 1])->assertNotFound();
        $this->actingAs($curieux)->deleteJson(api("goals/{$objectif['id']}"))->assertNotFound();

        $this->actingAs($this->lecteur)->deleteJson(api("goals/{$objectif['id']}"))->assertNoContent();
        $this->actingAs($this->lecteur)->getJson(api('goals'))->assertJsonCount(0, 'data');
    });

    it('affiche les objectifs actifs dans le résumé du jour', function () {
        objectif($this->lecteur, ['type' => 'minutes', 'periode' => 'jour', 'valeur_cible' => 20]);
        seanceObjectif($this->entree, '2026-12-09', minutes: 25);

        $this->actingAs($this->lecteur)->getJson(api('my-summary'))->assertOk()
            ->assertJsonPath('data.objectifs.0.type', 'minutes')
            ->assertJsonPath('data.objectifs.0.courante.atteint', true);
    });
});

describe('Mes statistiques', function () {
    it('résume une semaine, la compare à la précédente, sans les données des autres', function () {
        seanceObjectif($this->entree, '2026-12-03', pages: 5, minutes: 10);
        seanceObjectif($this->entree, '2026-12-07', pages: 20, minutes: 40);
        seanceObjectif($this->entree, '2026-12-07', pages: 10, minutes: 15);
        seanceObjectif($this->entree, '2026-12-09', pages: 30, minutes: 45);
        terminer($this->entree, '2026-12-09');
        $autre = User::factory()->create();
        seanceObjectif(ajouterLivre($autre, ['titre' => 'Secret']), '2026-12-08', pages: 500, minutes: 600);

        $donnees = $this->actingAs($this->lecteur)->getJson(api('statistics/weekly'))->assertOk()->json('data');

        expect($donnees)->toMatchArray([
            'periode' => 'semaine', 'debut' => '2026-12-07', 'fin' => '2026-12-13',
            'precedente' => '2026-12-06', 'suivante' => null, 'premiere_lecture' => '2026-12-03',
        ])->and($donnees['totaux'])->toBe([
            'minutes' => 100, 'pages' => 60, 'seances' => 3, 'jours_lecture' => 2,
            'livres_termines' => 1, 'mots' => 0, 'notes' => 0,
        ])->and($donnees['precedents'])->toMatchArray(['minutes' => 10, 'pages' => 5, 'seances' => 1])
            ->and($donnees['serie'])->toHaveCount(7)
            ->and($donnees['serie'][0])->toBe(['cle' => '2026-12-07', 'minutes' => 55, 'pages' => 30, 'seances' => 2])
            ->and($donnees['serie'][1]['minutes'])->toBe(0)
            ->and($donnees['livres'])->toHaveCount(1)
            ->and($donnees['livres'][0])->toMatchArray(['titre' => 'Allah n’est pas obligé', 'minutes' => 100])
            ->and($donnees['termines'][0])->toMatchArray(['titre' => 'Allah n’est pas obligé', 'termine_le' => '2026-12-09']);
    });

    it('navigue de mois en mois et d’année en année', function () {
        seanceObjectif($this->entree, '2026-03-15', pages: 12, minutes: 20);
        seanceObjectif($this->entree, '2026-03-20', pages: 8, minutes: 10);

        $mars = $this->actingAs($this->lecteur)->getJson(api('statistics/monthly?date=2026-03-04'))->assertOk()->json('data');
        expect($mars)->toMatchArray(['debut' => '2026-03-01', 'fin' => '2026-03-31', 'precedente' => '2026-02-28', 'suivante' => '2026-04-01'])
            ->and($mars['serie'])->toHaveCount(31)
            ->and($mars['totaux']['pages'])->toBe(20);

        $annee = $this->actingAs($this->lecteur)->getJson(api('statistics/yearly'))->assertOk()->json('data');
        expect($annee['serie'])->toHaveCount(12)
            ->and($annee['serie'][2])->toBe(['cle' => '2026-03', 'minutes' => 30, 'pages' => 20, 'seances' => 2])
            ->and($annee['suivante'])->toBeNull();
    });

    it('refuse une date invalide ou une période inconnue', function () {
        $this->actingAs($this->lecteur)->getJson(api('statistics/weekly?date=09-12-2026'))
            ->assertUnprocessable()->assertJsonValidationErrors(['date']);
        $this->actingAs($this->lecteur)->getJson(api('statistics/weekly?date=2030-01-01'))
            ->assertUnprocessable();
        $this->actingAs($this->lecteur)->getJson(api('statistics/daily'))->assertNotFound();
    });
});
