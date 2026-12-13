<?php

use App\Models\User;

it('résume mes lectures, sans rien compter des autres', function () {
    $lecteur = User::factory()->create();
    $termine = ajouterLivre($lecteur, ['titre' => 'Climbié', 'nombre_pages' => 200], ['statut' => 'termine']);
    $enCours = ajouterLivre($lecteur, ['titre' => 'Une si longue lettre', 'nombre_pages' => 165], ['statut' => 'en_cours']);
    ajouterLivre($lecteur, ['titre' => 'L’Enfant noir']);
    ajouterLivre(User::factory()->create(), ['titre' => 'Autre'], ['statut' => 'termine']);

    $this->actingAs($lecteur);
    $carnet = $this->postJson(api('notebooks'), ['titre' => 'Carnet'])->json('data.id');
    foreach ([[now()->subDay(), 30, 12], [now(), 45, 20]] as [$date, $minutes, $pages]) {
        $this->postJson(api("notebooks/{$carnet}/sessions"), [
            'livre_bibliotheque_id' => $enCours->id, 'date_lecture' => $date->toDateString(),
            'duree_minutes' => $minutes, 'pages_lues' => $pages,
        ])->assertCreated();
    }
    $this->postJson(api('reading-notes'), ['livre_id' => $termine->livre_id, 'type' => 'reflexion', 'contenu' => 'X'])->assertCreated();
    $this->postJson(api('quotes'), ['livre_id' => $termine->livre_id, 'texte' => 'Y', 'attribution' => 'Bernard Dadié'])->assertCreated();

    $this->getJson(api('my-summary'))->assertOk()
        ->assertJsonPath('data.livres', ['termines' => 1, 'en_cours' => 1, 'a_lire' => 1])
        ->assertJsonPath('data.seances', 2)
        ->assertJsonPath('data.minutes', 75)
        ->assertJsonPath('data.pages', 32)
        ->assertJsonPath('data.notes', 2)
        ->assertJsonPath('data.serie', 2)
        ->assertJsonCount(7, 'data.semaine')
        ->assertJsonPath('data.semaine.6.minutes', 45);

    $this->actingAs(User::factory()->create())->getJson(api('my-summary'))
        ->assertJsonPath('data.seances', 0)->assertJsonPath('data.serie', 0);
});

it('retrace mon activité récente, la plus récente d’abord', function () {
    $lecteur = User::factory()->create();
    $entree = ajouterLivre($lecteur, ['titre' => 'Une si longue lettre'], ['statut' => 'en_cours']);
    $this->actingAs($lecteur);

    $this->travelTo('2026-12-08 21:00:00');
    $this->postJson(api('reading-notes'), ['livre_id' => $entree->livre_id, 'type' => 'reflexion', 'contenu' => 'X', 'page' => 58])->assertCreated();
    $this->travelTo('2026-12-09 16:00:00');
    $carnet = $this->postJson(api('notebooks'), ['titre' => 'Carnet'])->json('data.id');
    $this->postJson(api("notebooks/{$carnet}/sessions"), [
        'livre_bibliotheque_id' => $entree->id, 'date_lecture' => '2026-12-09', 'duree_minutes' => 45, 'pages_lues' => 20,
    ])->assertCreated();
    $this->travelTo('2026-12-09 16:30:00');
    foreach (['opiniâtre', 'griot', 'palabre'] as $mot) {
        $this->postJson(api('vocabulary'), ['mot' => $mot, 'definition' => 'Une définition.', 'nature_grammaticale' => 'nom'])->assertCreated();
    }

    $activite = $this->getJson(api('my-summary'))->assertOk()->json('data.activite');

    expect(collect($activite)->pluck('type')->all())->toBe(['mots', 'seance', 'note'])
        ->and($activite[0])->toMatchArray(['nombre' => 3, 'lien' => '/vocabulaire'])
        ->and($activite[1])->toMatchArray(['minutes' => 45, 'livre' => 'Une si longue lettre'])
        ->and($activite[2])->toMatchArray(['page' => 58, 'livre' => 'Une si longue lettre']);

    $this->actingAs(User::factory()->create())->getJson(api('my-summary'))->assertJsonPath('data.activite', []);
});
